from __future__ import annotations

import re


def safe_filename(name: str, fallback: str = "download") -> str:
    name = re.sub(r"[\r\n\t]+", " ", name or "").strip()
    name = re.sub(r"[^\w\s().,\-\[\]]+", "", name, flags=re.UNICODE)
    name = re.sub(r"\s{2,}", " ", name).strip(" .")
    return (name or fallback)[:120]


def guess_mime(ext: str, has_video: bool) -> str:
    ext = (ext or "").lower()
    return {
        "mp4": "video/mp4",
        "m4v": "video/mp4",
        "webm": "video/webm" if has_video else "audio/webm",
        "mkv": "video/x-matroska",
        "m4a": "audio/mp4",
        "mp3": "audio/mpeg",
        "opus": "audio/ogg",
        "jpg": "image/jpeg",
        "jpeg": "image/jpeg",
        "png": "image/png",
        "webp": "image/webp",
        "gif": "image/gif",
    }.get(ext, "video/mp4" if has_video else "application/octet-stream")


def media_item(
    *,
    kind: str,
    url: str,
    ext: str,
    quality: str | None = None,
    width: int | None = None,
    height: int | None = None,
    fps: float | None = None,
    abr: float | None = None,
    filesize: int | None = None,
    has_video: bool = True,
    has_audio: bool = True,
    headers: dict | None = None,
    format_id: str | None = None,
    audio_url: str | None = None,
    needs_mux: bool = False,
) -> dict:
    """kind: video | audio | image"""
    if not quality:
        if kind == "audio":
            quality = f"{int(abr)}kbps" if abr else "audio"
        elif height:
            quality = f"{height}p"
        elif width:
            quality = f"{width}w"
        else:
            quality = "source"
    return {
        "kind": kind,
        "quality": quality,
        "ext": (ext or "mp4").lower(),
        "mime": guess_mime(ext, has_video and kind != "audio"),
        "width": width,
        "height": height,
        "fps": fps,
        "abr": abr,
        "filesize": filesize,
        "has_video": has_video and kind != "audio",
        "has_audio": has_audio and kind != "image",
        "needs_mux": needs_mux,
        "format_id": format_id,
        "_url": url,
        "_audio_url": audio_url,
        "_headers": headers or {},
    }


def public_view(item: dict, link: str) -> dict:
    """Strip internals before returning an item to the client."""
    out = {k: v for k, v in item.items() if not k.startswith("_")}
    out["url"] = link
    return out
