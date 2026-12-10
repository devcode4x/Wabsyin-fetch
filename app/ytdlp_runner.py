from __future__ import annotations

import asyncio
import logging

import yt_dlp
from yt_dlp.utils import DownloadError, ExtractorError

from .config import settings
from .errors import DownloadUnavailable
from .media import media_item

log = logging.getLogger("ytdlp")
_semaphore = asyncio.Semaphore(settings.max_concurrent_extractions)


class _QuietLogger:
    def debug(self, msg): log.debug(msg)
    def info(self, msg): log.debug(msg)
    def warning(self, msg): log.debug(msg)
    def error(self, msg): log.warning(msg)


def base_argv() -> list[str]:
    """CLI arguments are translated by yt_dlp.parse_options so option names
    can never drift from the yt-dlp version installed."""
    argv = [
        "--ignore-config",
        "--no-warnings",
        "--no-playlist",
        "--no-cookies-from-browser",
        "--no-call-home",
        "--retries", "3",
        "--extractor-retries", "3",
        "--socket-timeout", str(settings.request_timeout),
        "--js-runtimes", settings.js_runtime,
    ]
    if settings.proxy_url:
        argv += ["--proxy", settings.proxy_url]
    return argv


def _build_opts(extra_argv: list[str] | None) -> dict:
    parsed = yt_dlp.parse_options(base_argv() + list(extra_argv or []))
    opts = getattr(parsed, "ydl_opts", None)
    if opts is None:  # older yt-dlp returned a plain tuple
        opts = parsed[-1]
    opts = dict(opts)
    opts.update(
        {
            "quiet": True,
            "no_warnings": True,
            "skip_download": True,
            "noplaylist": True,
            "noprogress": True,
            "cachedir": settings.cache_dir,
            "logger": _QuietLogger(),
            # Hard guarantee: no cookies, ever.
            "cookiefile": None,
            "cookiesfrombrowser": None,
            "username": None,
            "password": None,
        }
    )
    return opts


def _extract_sync(url: str, extra_argv: list[str] | None) -> dict:
    with yt_dlp.YoutubeDL(_build_opts(extra_argv)) as ydl:
        info = ydl.extract_info(url, download=False)
        return ydl.sanitize_info(info)


async def extract_info(url: str, extra_argv: list[str] | None = None, *, platform: str = "") -> dict:
    async with _semaphore:
        try:
            return await asyncio.wait_for(
                asyncio.to_thread(_extract_sync, url, extra_argv),
                timeout=settings.extract_timeout,
            )
        except asyncio.TimeoutError as exc:
            raise DownloadUnavailable("Extraction timed out", platform=platform) from exc
        except (DownloadError, ExtractorError) as exc:
            raise DownloadUnavailable(_clean(str(exc)), platform=platform) from exc
        except Exception as exc:  # noqa: BLE001
            raise DownloadUnavailable(_clean(str(exc)) or "Extraction failed", platform=platform) from exc


def _clean(message: str) -> str:
    message = message.replace("\n", " ").strip()
    for noise in ("ERROR: ", "\u001b[0;31m", "\u001b[0m"):
        message = message.replace(noise, "")
    if "Sign in to confirm" in message or "login required" in message.lower():
        return (
            "Blocked by the platform for this server IP. Cookies are not used by design; "
            "retry later or route the service through a cleaner egress IP."
        )
    return message[:400]


def formats_to_media(info: dict) -> list[dict]:
    """Turn yt-dlp formats into our media items, keeping only directly streamable HTTP formats."""
    items: list[dict] = []
    seen: set[str] = set()

    for fmt in info.get("formats") or []:
        url = fmt.get("url")
        if not url or url in seen:
            continue
        if fmt.get("has_drm"):
            continue
        protocol = (fmt.get("protocol") or "").lower()
        if protocol not in ("https", "http"):
            continue

        vcodec = (fmt.get("vcodec") or "none").lower()
        acodec = (fmt.get("acodec") or "none").lower()
        has_video = vcodec not in ("none", "")
        has_audio = acodec not in ("none", "")
        if not has_video and not has_audio:
            continue
        if (fmt.get("ext") or "") in ("mhtml", "3gp") and not has_audio:
            continue

        seen.add(url)
        items.append(
            media_item(
                kind="video" if has_video else "audio",
                url=url,
                ext=fmt.get("ext") or ("mp4" if has_video else "m4a"),
                quality=fmt.get("format_note") if has_video else None,
                width=fmt.get("width"),
                height=fmt.get("height"),
                fps=fmt.get("fps"),
                abr=fmt.get("abr"),
                filesize=fmt.get("filesize") or fmt.get("filesize_approx"),
                has_video=has_video,
                has_audio=has_audio,
                headers=fmt.get("http_headers") or {},
                format_id=str(fmt.get("format_id") or ""),
            )
        )

    if not items and info.get("url"):
        items.append(
            media_item(
                kind="video",
                url=info["url"],
                ext=info.get("ext") or "mp4",
                width=info.get("width"),
                height=info.get("height"),
                headers=info.get("http_headers") or {},
            )
        )
    return items


def info_envelope(info: dict, platform: str, media: list[dict]) -> dict:
    return {
        "platform": platform,
        "id": str(info.get("id") or ""),
        "title": info.get("title") or info.get("description") or platform.title(),
        "description": (info.get("description") or "")[:1000] or None,
        "uploader": info.get("uploader") or info.get("channel") or info.get("uploader_id"),
        "duration": info.get("duration"),
        "thumbnail": info.get("thumbnail"),
        "webpage_url": info.get("webpage_url"),
        "is_live": bool(info.get("is_live")),
        "media": media,
    }
