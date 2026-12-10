from __future__ import annotations

import re

from ..config import settings
from ..errors import DownloadUnavailable
from ..ytdlp_runner import extract_info, formats_to_media, info_envelope

URL_RE = re.compile(
    r"^https?://(?:[\w-]+\.)?(?:youtube\.com|youtube-nocookie\.com|youtu\.be)/", re.IGNORECASE
)
ID_RE = re.compile(
    r"(?:youtu\.be/|/shorts/|/live/|/embed/|/v/|[?&]v=)(?P<id>[A-Za-z0-9_-]{11})"
)

PLATFORM = "youtube"


def matches(url: str) -> bool:
    return bool(URL_RE.match(url))


def canonical(url: str) -> str:
    match = ID_RE.search(url)
    if match:
        return f"https://www.youtube.com/watch?v={match.group('id')}"
    return url


def _extra_argv() -> list[str]:
    return [
        "--extractor-args", f"youtube:player_client={settings.youtube_clients}",
        "--extractor-args", f"youtubepot-bgutilhttp:base_url={settings.pot_base_url}",
    ]


async def extract(url: str) -> dict:
    info = await extract_info(canonical(url), _extra_argv(), platform=PLATFORM)

    if info.get("_type") == "playlist":
        entries = [e for e in (info.get("entries") or []) if e]
        if not entries:
            raise DownloadUnavailable("Playlist contains no downloadable video", platform=PLATFORM)
        info = entries[0]

    media = formats_to_media(info)
    if not media:
        raise DownloadUnavailable(
            "No streamable format returned. The JS runtime or PO token provider may be down.",
            platform=PLATFORM,
        )
    return info_envelope(info, PLATFORM, media)
