from __future__ import annotations

import asyncio
import urllib.parse

from fastapi.responses import StreamingResponse

from .config import settings
from .errors import UpstreamError
from .httpc import new_client

CHUNK = 1 << 16
HOP_BY_HOP = {"connection", "keep-alive", "transfer-encoding", "upgrade", "content-encoding"}


def _disposition(filename: str) -> str:
    quoted = urllib.parse.quote(filename)
    return f'attachment; filename="{filename.encode("ascii", "ignore").decode() or "download"}"; filename*=UTF-8\'\'{quoted}'


async def stream_remote(
    url: str,
    upstream_headers: dict,
    request_headers,
    filename: str,
    mime: str,
) -> StreamingResponse:
    client = new_client(timeout=None)
    headers = {"User-Agent": settings.user_agent, **(upstream_headers or {})}
    range_header = request_headers.get("range")
    if range_header:
        headers["Range"] = range_header

    request = client.build_request("GET", url, headers=headers)
    try:
        response = await client.send(request, stream=True)
    except Exception as exc:  # noqa: BLE001
        await client.aclose()
        raise UpstreamError(f"Could not reach the media host: {type(exc).__name__}") from exc

    if response.status_code >= 400:
        status = response.status_code
        await response.aclose()
        await client.aclose()
        raise UpstreamError(f"Media host returned HTTP {status}. The link may have expired.")

    out_headers = {"Accept-Ranges": "bytes", "Content-Disposition": _disposition(filename)}
    for key in ("content-length", "content-range", "last-modified", "etag"):
        if key in response.headers:
            out_headers[key.title()] = response.headers[key]

    async def body():
        try:
            async for chunk in response.aiter_bytes(CHUNK):
                yield chunk
        finally:
            await response.aclose()
            await client.aclose()

    return StreamingResponse(
        body(),
        status_code=response.status_code,
        headers=out_headers,
        media_type=response.headers.get("content-type") or mime,
    )


def _ffmpeg_input(url: str, upstream_headers: dict) -> list[str]:
    args = [
        "-user_agent", upstream_headers.get("User-Agent", settings.user_agent),
        "-reconnect", "1",
        "-reconnect_streamed", "1",
        "-reconnect_delay_max", "5",
    ]
    extra = "".join(
        f"{k}: {v}\r\n" for k, v in (upstream_headers or {}).items() if k.lower() != "user-agent"
    )
    if extra:
        args += ["-headers", extra]
    return args + ["-i", url]


async def stream_mux(
    video_url: str,
    audio_url: str,
    upstream_headers: dict,
    filename: str,
) -> StreamingResponse:
    command = [settings.ffmpeg, "-hide_banner", "-loglevel", "error", "-nostdin"]
    command += _ffmpeg_input(video_url, upstream_headers)
    command += _ffmpeg_input(audio_url, upstream_headers)
    command += [
        "-map", "0:v:0",
        "-map", "1:a:0",
        "-c", "copy",
        "-movflags", "frag_keyframe+empty_moov+default_base_moof",
        "-f", "mp4",
        "pipe:1",
    ]

    process = await asyncio.create_subprocess_exec(
        *command, stdout=asyncio.subprocess.PIPE, stderr=asyncio.subprocess.DEVNULL
    )

    async def body():
        try:
            while True:
                chunk = await process.stdout.read(CHUNK)
                if not chunk:
                    break
                yield chunk
        finally:
            if process.returncode is None:
                try:
                    process.kill()
                except ProcessLookupError:
                    pass
            await process.wait()

    return StreamingResponse(
        body(),
        headers={
            "Content-Disposition": _disposition(filename),
            "Cache-Control": "private, no-store",
        },
        media_type="video/mp4",
    )
