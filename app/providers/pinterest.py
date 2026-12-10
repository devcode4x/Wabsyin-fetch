from __future__ import annotations

import json
import re

from ..errors import DownloadUnavailable
from ..httpc import BROWSER_HEADERS, PINTEREST_API_HEADERS, new_client
from ..media import media_item
from ..ytdlp_runner import extract_info, formats_to_media, info_envelope

PLATFORM = "pinterest"

URL_RE = re.compile(r"^https?://(?:[\w-]+\.)?(?:pinterest\.[\w.]+|pin\.it)/", re.IGNORECASE)
PIN_RE = re.compile(r"/pin/(?:[\w-]+--)?(?P<id>\d+)", re.IGNORECASE)
SHORT_RE = re.compile(r"^https?://pin\.it/", re.IGNORECASE)


def matches(url: str) -> bool:
    return bool(URL_RE.match(url))


async def _resolve_short(url: str) -> str:
    if not SHORT_RE.match(url):
        return url
    async with new_client(BROWSER_HEADERS) as client:
        response = await client.get(url)
        final = str(response.url)
        if PIN_RE.search(final):
            return final
        match = re.search(r'https://www\.pinterest\.com/pin/\d+', response.text)
        return match.group(0) if match else final


async def _call_api(pin_id: str) -> dict:
    options = {"field_set_key": "unauth_react_main_pin", "id": pin_id}
    params = {"data": json.dumps({"options": options}, separators=(",", ":"))}
    headers = dict(PINTEREST_API_HEADERS)
    headers["Referer"] = f"https://www.pinterest.com/pin/{pin_id}/"
    async with new_client(headers) as client:
        response = await client.get(
            "https://www.pinterest.com/resource/PinResource/get/", params=params
        )
    if response.status_code != 200:
        raise DownloadUnavailable(f"Pinterest API returned HTTP {response.status_code}", platform=PLATFORM)
    try:
        return response.json()["resource_response"]["data"]
    except Exception as exc:  # noqa: BLE001
        raise DownloadUnavailable("Pin data could not be parsed", platform=PLATFORM) from exc


def _videos_from_list(video_list: dict) -> list[dict]:
    items = []
    for format_id, entry in (video_list or {}).items():
        if not isinstance(entry, dict):
            continue
        url = entry.get("url")
        if not url or url.endswith(".m3u8"):
            continue
        items.append(
            media_item(
                kind="video",
                url=url,
                ext="mp4",
                width=entry.get("width"),
                height=entry.get("height"),
                format_id=format_id,
                headers={"Referer": "https://www.pinterest.com/"},
            )
        )
    return items


def _images_from_dict(images: dict) -> list[dict]:
    items = []
    best = None
    for key, entry in (images or {}).items():
        if not isinstance(entry, dict) or not entry.get("url"):
            continue
        area = (entry.get("width") or 0) * (entry.get("height") or 0)
        if key in ("orig", "originals") or best is None or area > (best[0] or 0):
            if key in ("orig", "originals"):
                best = (10**9, entry)
            elif area > (best[0] if best else 0):
                best = (area, entry)
    if best:
        entry = best[1]
        url = entry["url"]
        ext = "png" if url.lower().endswith(".png") else ("gif" if url.lower().endswith(".gif") else "jpg")
        items.append(
            media_item(
                kind="image",
                url=url,
                ext=ext,
                width=entry.get("width"),
                height=entry.get("height"),
                has_video=False,
                has_audio=False,
                headers={"Referer": "https://www.pinterest.com/"},
            )
        )
    return items


def _collect(data: dict) -> list[dict]:
    media: list[dict] = []

    media.extend(_videos_from_list(((data.get("videos") or {}).get("video_list")) or {}))

    story = data.get("story_pin_data") or {}
    for page in story.get("pages") or []:
        for block in page.get("blocks") or []:
            video = block.get("video") or {}
            media.extend(_videos_from_list(video.get("video_list") or {}))
            image = block.get("image") or {}
            media.extend(_images_from_dict(image.get("images") or {}))

    for slot in ((data.get("carousel_data") or {}).get("carousel_slots")) or []:
        media.extend(_images_from_dict(slot.get("images") or {}))

    if isinstance(data.get("images"), dict):
        media.extend(_images_from_dict(data["images"]))

    deduped, seen = [], set()
    for item in media:
        if item["_url"] in seen:
            continue
        seen.add(item["_url"])
        deduped.append(item)
    return deduped


async def extract(url: str) -> dict:
    url = await _resolve_short(url)
    match = PIN_RE.search(url)
    if not match:
        raise DownloadUnavailable("Only direct pin links are supported", platform=PLATFORM)
    pin_id = match.group("id")

    data = await _call_api(pin_id)

    embed_src = ((data.get("embed") or {}).get("src")) or ""
    domain = (data.get("domain") or "").lower()
    if embed_src and domain != "uploaded by user":
        try:
            info = await extract_info(embed_src, platform=PLATFORM)
            embedded = formats_to_media(info)
            if embedded:
                envelope = info_envelope(info, PLATFORM, embedded)
                envelope["webpage_url"] = f"https://www.pinterest.com/pin/{pin_id}/"
                return envelope
        except DownloadUnavailable:
            pass

    media = _collect(data)
    if not media:
        raise DownloadUnavailable("This pin has no downloadable media", platform=PLATFORM)

    attribution = data.get("closeup_attribution") or {}
    duration = next((None for _ in ()), None)
    video_entry = ((data.get("videos") or {}).get("video_list") or {})
    for entry in video_entry.values():
        if isinstance(entry, dict) and entry.get("duration"):
            duration = round(entry["duration"] / 1000, 2)
            break

    return {
        "platform": PLATFORM,
        "id": pin_id,
        "title": (data.get("title") or data.get("grid_title") or f"Pinterest pin {pin_id}").strip()[:200],
        "description": data.get("seo_description") or data.get("description"),
        "uploader": attribution.get("full_name") or data.get("domain"),
        "duration": duration,
        "thumbnail": next((m["_url"] for m in media if m["kind"] == "image"), None),
        "webpage_url": f"https://www.pinterest.com/pin/{pin_id}/",
        "is_live": False,
        "media": media,
    }
