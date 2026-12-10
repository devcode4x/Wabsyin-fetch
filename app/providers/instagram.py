from __future__ import annotations

import json
import re

from ..config import settings
from ..errors import DownloadUnavailable
from ..httpc import BROWSER_HEADERS, INSTAGRAM_API_HEADERS, new_client
from ..media import media_item
from ..ytdlp_runner import extract_info, formats_to_media, info_envelope

PLATFORM = "instagram"

URL_RE = re.compile(r"^https?://(?:www\.)?instagram\.com/", re.IGNORECASE)
CODE_RE = re.compile(
    r"instagram\.com/(?:[^/?#]+/)?(?:p|reel|reels|tv)/(?P<code>[A-Za-z0-9_-]+)", re.IGNORECASE
)
SHARE_RE = re.compile(r"instagram\.com/share/", re.IGNORECASE)

_ALPHABET = "ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789-_"
CDN_HEADERS = {"Referer": "https://www.instagram.com/", "User-Agent": settings.user_agent}


def matches(url: str) -> bool:
    return bool(URL_RE.match(url))


def _shortcode_to_pk(shortcode: str) -> int:
    code = shortcode[:-28] if len(shortcode) > 28 else shortcode
    value = 0
    for char in code:
        value = value * 64 + _ALPHABET.index(char)
    return value


async def _resolve_share_link(url: str) -> str:
    if not SHARE_RE.search(url):
        return url
    async with new_client(BROWSER_HEADERS) as client:
        response = await client.get(url)
        return str(response.url)


def _pick_images(candidates: list[dict]) -> list[dict]:
    items = []
    seen = set()
    for candidate in sorted(candidates, key=lambda c: (c.get("width") or 0), reverse=True):
        url = candidate.get("url")
        if not url or url in seen:
            continue
        seen.add(url)
        items.append(
            media_item(
                kind="image",
                url=url,
                ext="jpg",
                width=candidate.get("width"),
                height=candidate.get("height"),
                has_video=False,
                has_audio=False,
                headers=CDN_HEADERS,
            )
        )
        if len(items) >= 3:
            break
    return items


def _media_from_api_node(node: dict) -> list[dict]:
    items: list[dict] = []
    for version in node.get("video_versions") or []:
        url = version.get("url")
        if not url:
            continue
        items.append(
            media_item(
                kind="video",
                url=url,
                ext="mp4",
                width=version.get("width"),
                height=version.get("height"),
                headers=CDN_HEADERS,
                format_id=str(version.get("type") or version.get("id") or ""),
            )
        )
    candidates = (node.get("image_versions2") or {}).get("candidates") or []
    items.extend(_pick_images(candidates))
    return items


async def _via_private_web_api(code: str) -> dict | None:
    pk = _shortcode_to_pk(code)
    endpoints = (
        f"https://www.instagram.com/api/v1/media/{pk}/info/",
        f"https://i.instagram.com/api/v1/media/{pk}/info/",
    )
    async with new_client(INSTAGRAM_API_HEADERS) as client:
        for endpoint in endpoints:
            try:
                response = await client.get(endpoint)
            except Exception:
                continue
            if response.status_code != 200 or "application/json" not in response.headers.get("content-type", ""):
                continue
            data = response.json()
            items = data.get("items") or []
            if not items:
                continue
            item = items[0]
            media: list[dict] = []
            for child in item.get("carousel_media") or []:
                media.extend(_media_from_api_node(child))
            if not media:
                media = _media_from_api_node(item)
            if not media:
                continue
            user = item.get("user") or {}
            return {
                "platform": PLATFORM,
                "id": code,
                "title": ((item.get("caption") or {}).get("text") or f"Instagram post {code}")[:200],
                "description": ((item.get("caption") or {}).get("text") or None),
                "uploader": user.get("username"),
                "duration": item.get("video_duration"),
                "thumbnail": next((m["_url"] for m in media if m["kind"] == "image"), None),
                "webpage_url": f"https://www.instagram.com/p/{code}/",
                "is_live": False,
                "media": media,
            }
    return None


def _walk_graphql_node(node: dict) -> list[dict]:
    items: list[dict] = []
    video_url = node.get("video_url")
    if video_url:
        dims = node.get("dimensions") or {}
        items.append(
            media_item(
                kind="video",
                url=video_url,
                ext="mp4",
                width=dims.get("width"),
                height=dims.get("height"),
                headers=CDN_HEADERS,
            )
        )
    display = node.get("display_url") or node.get("thumbnail_src")
    if display:
        dims = node.get("dimensions") or {}
        items.append(
            media_item(
                kind="image",
                url=display,
                ext="jpg",
                width=dims.get("width"),
                height=dims.get("height"),
                has_video=False,
                has_audio=False,
                headers=CDN_HEADERS,
            )
        )
    return items


async def _via_embed(code: str) -> dict | None:
    url = f"https://www.instagram.com/p/{code}/embed/captioned/"
    async with new_client(BROWSER_HEADERS) as client:
        response = await client.get(url)
    if response.status_code != 200:
        return None
    html = response.text

    shortcode_media = None
    match = re.search(r'"contextJSON"\s*:\s*"((?:\\.|[^"\\])*)"', html)
    if match:
        try:
            context = json.loads(json.loads(f'"{match.group(1)}"'))
            shortcode_media = (context.get("gql_data") or {}).get("shortcode_media")
        except Exception:
            shortcode_media = None

    media: list[dict] = []
    owner = None
    caption = None

    if shortcode_media:
        owner = (shortcode_media.get("owner") or {}).get("username")
        caption = (
            ((shortcode_media.get("edge_media_to_caption") or {}).get("edges") or [{}])[0]
            .get("node", {})
            .get("text")
        )
        children = (shortcode_media.get("edge_sidecar_to_children") or {}).get("edges") or []
        if children:
            for edge in children:
                media.extend(_walk_graphql_node(edge.get("node") or {}))
        else:
            media.extend(_walk_graphql_node(shortcode_media))
    else:
        for raw in re.findall(r'"video_url":"([^"]+)"', html):
            media.append(
                media_item(kind="video", url=raw.replace("\\u0026", "&").replace("\\/", "/"),
                           ext="mp4", headers=CDN_HEADERS)
            )
        for raw in re.findall(r'"display_url":"([^"]+)"', html)[:3]:
            media.append(
                media_item(kind="image", url=raw.replace("\\u0026", "&").replace("\\/", "/"),
                           ext="jpg", has_video=False, has_audio=False, headers=CDN_HEADERS)
            )
        og = re.search(r'<meta property="og:image" content="([^"]+)"', html)
        if og and not media:
            media.append(
                media_item(kind="image", url=og.group(1), ext="jpg",
                           has_video=False, has_audio=False, headers=CDN_HEADERS)
            )

    if not media:
        return None

    return {
        "platform": PLATFORM,
        "id": code,
        "title": (caption or f"Instagram post {code}")[:200],
        "description": caption,
        "uploader": owner,
        "duration": None,
        "thumbnail": next((m["_url"] for m in media if m["kind"] == "image"), None),
        "webpage_url": f"https://www.instagram.com/p/{code}/",
        "is_live": False,
        "media": media,
    }


async def _via_ytdlp(code: str) -> dict | None:
    extra = [
        "--extractor-args", "instagram:app_id=936619743392459",
        "--impersonate", settings.impersonate,
    ]
    info = await extract_info(f"https://www.instagram.com/p/{code}/", extra, platform=PLATFORM)
    if info.get("_type") == "playlist":
        media: list[dict] = []
        for entry in info.get("entries") or []:
            media.extend(formats_to_media(entry))
        if not media:
            return None
        return info_envelope(info, PLATFORM, media)
    media = formats_to_media(info)
    return info_envelope(info, PLATFORM, media) if media else None


async def extract(url: str) -> dict:
    url = await _resolve_share_link(url)
    match = CODE_RE.search(url)
    if not match:
        raise DownloadUnavailable(
            "Only public post, reel and IGTV links are supported", platform=PLATFORM
        )
    code = match.group("code")

    attempts = []
    for strategy in (_via_private_web_api, _via_embed, _via_ytdlp):
        try:
            result = await strategy(code)
        except DownloadUnavailable as exc:
            attempts.append(f"{strategy.__name__}: {exc.message}")
            continue
        except Exception as exc:  # noqa: BLE001
            attempts.append(f"{strategy.__name__}: {type(exc).__name__}")
            continue
        if result and result.get("media"):
            return result
        attempts.append(f"{strategy.__name__}: empty")

    raise DownloadUnavailable(
        "This Instagram post could not be extracted without cookies. "
        "It may be private, age-gated, or the server IP is rate-limited.",
        platform=PLATFORM,
        detail=attempts,
    )
