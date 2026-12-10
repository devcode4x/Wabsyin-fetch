from __future__ import annotations

import asyncio
import shutil
import time
from pathlib import Path

import httpx
from fastapi import FastAPI, Query, Request
from fastapi.exceptions import RequestValidationError
from fastapi.middleware.cors import CORSMiddleware
from fastapi.responses import JSONResponse

from .cache import RateLimiter
from .config import settings
from .errors import ApiError, DownloadUnavailable, RateLimited
from .media import public_view, safe_filename
from .resolver import resolve
from .select import pick_media
from .signing import sign, verify
from .stream import stream_mux, stream_remote

app = FastAPI(
    title="Wabsyin Cookieless Downloader API",
    description=(
        "Downloads public YouTube, Instagram and Pinterest media. "
        "It never accepts, stores or sends account cookies."
    ),
    version="1.0.0",
    docs_url="/docs",
    redoc_url="/redoc",
    openapi_url="/openapi.json",
)

origins = settings.cors_origins or ["*"]
app.add_middleware(
    CORSMiddleware,
    allow_origins=origins,
    allow_credentials=False,
    allow_methods=["GET", "HEAD", "OPTIONS"],
    allow_headers=["Accept", "Content-Type", "Range", "X-API-Key"],
    expose_headers=[
        "Accept-Ranges",
        "Content-Length",
        "Content-Range",
        "Content-Disposition",
    ],
)

rate_limiter = RateLimiter(settings.rate_limit_per_minute)


def _client_ip(request: Request) -> str:
    forwarded = request.headers.get("x-forwarded-for", "")
    if forwarded:
        return forwarded.split(",", 1)[0].strip()
    return request.client.host if request.client else "unknown"


@app.middleware("http")
async def security_middleware(request: Request, call_next):
    if request.url.path.startswith("/api/"):
        if settings.api_keys:
            supplied = request.headers.get("x-api-key", "")
            if supplied not in settings.api_keys:
                return JSONResponse(
                    status_code=401,
                    content={
                        "ok": False,
                        "error": "unauthorized",
                        "message": "A valid X-API-Key header is required",
                    },
                )

        allowed = await rate_limiter.check(_client_ip(request))
        if not allowed:
            error = RateLimited("Too many requests; retry after the next minute")
            return JSONResponse(
                status_code=error.status,
                content=error.payload(),
                headers={"Retry-After": "60"},
            )

    started = time.perf_counter()
    response = await call_next(request)
    response.headers["X-Response-Time-Ms"] = str(
        round((time.perf_counter() - started) * 1000, 2)
    )
    response.headers["X-Content-Type-Options"] = "nosniff"
    response.headers["Referrer-Policy"] = "no-referrer"
    return response


@app.exception_handler(ApiError)
async def api_error_handler(_request: Request, exc: ApiError):
    return JSONResponse(status_code=exc.status, content=exc.payload())


@app.exception_handler(RequestValidationError)
async def validation_error_handler(_request: Request, exc: RequestValidationError):
    return JSONResponse(
        status_code=422,
        content={
            "ok": False,
            "error": "invalid_request",
            "message": "The request parameters are invalid",
            "detail": exc.errors(),
        },
    )


@app.exception_handler(Exception)
async def unexpected_error_handler(_request: Request, exc: Exception):
    return JSONResponse(
        status_code=500,
        content={
            "ok": False,
            "error": "internal_error",
            "message": type(exc).__name__,
        },
    )


def _base_url(request: Request) -> str:
    if settings.public_base_url:
        return settings.public_base_url
    return str(request.base_url).rstrip("/")


def _extension(item: dict) -> str:
    extension = (item.get("ext") or "").lower()
    if item.get("needs_mux"):
        return "mp4"
    if extension:
        return extension
    if item.get("kind") == "image":
        return "jpg"
    if item.get("kind") == "audio":
        return "m4a"
    return "mp4"


def _filename(result: dict, item: dict, index: int | None = None) -> str:
    title = safe_filename(result.get("title") or result.get("id") or "download")
    suffix = f"-{index}" if index is not None else ""
    quality = safe_filename(item.get("quality") or "source")
    return f"{title}{suffix}-{quality}.{_extension(item)}"


def _token_for(result: dict, item: dict, filename: str) -> str:
    payload = {
        "platform": result["platform"],
        "url": item["_url"],
        "audio_url": item.get("_audio_url"),
        "headers": item.get("_headers") or {},
        "filename": filename,
        "mime": item.get("mime") or "application/octet-stream",
        "mux": bool(item.get("needs_mux") and item.get("_audio_url")),
    }
    return sign(payload)


def _signed_item(
    request: Request,
    result: dict,
    item: dict,
    index: int | None = None,
) -> dict:
    filename = _filename(result, item, index)
    token = _token_for(result, item, filename)
    link = f"{_base_url(request)}/api/v1/file?t={token}"
    public = public_view(item, link)
    public["filename"] = filename
    public["expires_in"] = settings.link_ttl
    return public


async def _pot_status() -> bool:
    try:
        async with httpx.AsyncClient(
            timeout=2,
            follow_redirects=False,
            trust_env=False,
        ) as client:
            response = await client.get(settings.pot_base_url)
        return response.status_code < 500
    except Exception:
        return False


@app.get("/")
async def root():
    return {
        "ok": True,
        "service": "Wabsyin Cookieless Downloader API",
        "version": app.version,
        "docs": "/docs",
        "platforms": ["youtube", "instagram", "pinterest"],
        "cookies": False,
    }


@app.get("/health")
async def health():
    pot_ok = await _pot_status()
    ffmpeg_ok = shutil.which(settings.ffmpeg) is not None
    runtime_ok = shutil.which(settings.js_runtime.split(":", 1)[0]) is not None

    return {
        "ok": ffmpeg_ok and runtime_ok,
        "status": "healthy" if ffmpeg_ok and runtime_ok else "degraded",
        "components": {
            "ffmpeg": ffmpeg_ok,
            "js_runtime": runtime_ok,
            "po_token_provider": pot_ok,
        },
        "po_token_note": (
            "ready"
            if pot_ok
            else "unavailable; YouTube fallback clients may still work"
        ),
    }


@app.get("/api/v1/info")
async def information(
    request: Request,
    url: str = Query(..., min_length=8, max_length=2048),
    refresh: bool = Query(False),
):
    result = await resolve(url, use_cache=not refresh)
    media = [
        _signed_item(request, result, item, index if len(result["media"]) > 1 else None)
        for index, item in enumerate(result["media"], start=1)
    ]

    return {
        "ok": True,
        "platform": result["platform"],
        "id": result["id"],
        "title": result["title"],
        "description": result.get("description"),
        "uploader": result.get("uploader"),
        "duration": result.get("duration"),
        "thumbnail": result.get("thumbnail"),
        "webpage_url": result.get("webpage_url"),
        "is_live": result.get("is_live", False),
        "media_count": len(media),
        "media": media,
    }


@app.api_route("/api/v1/download", methods=["GET", "HEAD"])
async def download(
    request: Request,
    url: str = Query(..., min_length=8, max_length=2048),
    quality: str = Query("best", pattern=r"^(best|worst|audio|2160p?|1440p?|1080p?|720p?|480p?|360p?|240p?)$"),
):
    result = await resolve(url)
    selected = pick_media(result["media"], quality)
    filename = _filename(result, selected)

    if selected.get("needs_mux") and selected.get("_audio_url"):
        if request.method == "HEAD":
            return JSONResponse(
                status_code=405,
                content={
                    "ok": False,
                    "error": "head_unavailable",
                    "message": "HEAD is unavailable for dynamically muxed video",
                },
            )
        return await stream_mux(
            selected["_url"],
            selected["_audio_url"],
            selected.get("_headers") or {},
            filename,
        )

    return await stream_remote(
        selected["_url"],
        selected.get("_headers") or {},
        request.headers,
        filename,
        selected.get("mime") or "application/octet-stream",
    )


@app.api_route("/api/v1/file", methods=["GET", "HEAD"])
async def signed_file(request: Request, t: str = Query(..., min_length=20)):
    payload = verify(t)

    if payload.get("mux"):
        if not payload.get("audio_url"):
            raise DownloadUnavailable("Signed mux link has no audio stream")
        if request.method == "HEAD":
            return JSONResponse(
                status_code=405,
                content={
                    "ok": False,
                    "error": "head_unavailable",
                    "message": "HEAD is unavailable for dynamically muxed video",
                },
            )
        return await stream_mux(
            payload["url"],
            payload["audio_url"],
            payload.get("headers") or {},
            safe_filename(Path(payload["filename"]).stem) + ".mp4",
        )

    return await stream_remote(
        payload["url"],
        payload.get("headers") or {},
        request.headers,
        payload.get("filename") or "download",
        payload.get("mime") or "application/octet-stream",
    )
