from __future__ import annotations

from .config import settings
from .errors import DownloadUnavailable

LADDER = ("2160", "1440", "1080", "720", "480", "360", "240", "144")


def _height(item: dict) -> int:
    return int(item.get("height") or 0)


def pick_media(media: list[dict], quality: str = "best") -> dict:
    """Choose one media item. May return a video-only item paired with audio for muxing."""
    if not media:
        raise DownloadUnavailable("No downloadable media found")

    quality = (quality or "best").strip().lower().rstrip("p")

    images = [m for m in media if m["kind"] == "image"]
    audios = [m for m in media if m["kind"] == "audio"]
    videos = [m for m in media if m["kind"] == "video"]

    if quality == "audio":
        if audios:
            return max(audios, key=lambda m: (m.get("abr") or 0, m.get("filesize") or 0))
        with_audio = [m for m in videos if m["has_audio"]]
        if with_audio:
            return min(with_audio, key=lambda m: (_height(m), m.get("filesize") or 0))
        raise DownloadUnavailable("No audio stream available")

    if not videos:
        if images:
            if quality == "worst":
                return min(images, key=lambda m: (m.get("width") or 0) * (m.get("height") or 0))
            return max(images, key=lambda m: (m.get("width") or 0) * (m.get("height") or 0))
        if audios:
            return max(audios, key=lambda m: m.get("abr") or 0)
        raise DownloadUnavailable("No downloadable media found")

    target = int(quality) if quality.isdigit() else (0 if quality == "worst" else 10000)

    progressive = [m for m in videos if m["has_audio"]]
    video_only = [m for m in videos if not m["has_audio"]]

    def best_under(items: list[dict]) -> dict | None:
        fitting = [m for m in items if _height(m) <= target] or items
        if quality == "worst":
            return min(fitting, key=lambda m: (_height(m), m.get("filesize") or 0)) if fitting else None
        return max(fitting, key=lambda m: (_height(m), m.get("fps") or 0, m.get("filesize") or 0)) if fitting else None

    best_prog = best_under(progressive)
    best_vo = best_under(video_only)

    if best_vo and settings.enable_mux and audios:
        if not best_prog or _height(best_vo) > _height(best_prog):
            audio = max(audios, key=lambda m: (m.get("abr") or 0))
            merged = dict(best_vo)
            merged["needs_mux"] = True
            merged["has_audio"] = True
            merged["ext"] = "mp4"
            merged["mime"] = "video/mp4"
            merged["filesize"] = None
            merged["_audio_url"] = audio["_url"]
            return merged

    if best_prog:
        return best_prog
    if best_vo:
        return best_vo
    raise DownloadUnavailable("No playable video stream available")


def ladder_label(quality: str) -> str:
    return quality if quality in LADDER else "best"
