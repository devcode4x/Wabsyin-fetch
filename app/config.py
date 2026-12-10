from __future__ import annotations

import os
import secrets


def _env(name: str, default: str = "") -> str:
    value = os.getenv(name)
    return value if value not in (None, "") else default


def _int(name: str, default: int) -> int:
    try:
        return int(_env(name, str(default)))
    except ValueError:
        return default


def _bool(name: str, default: bool = False) -> bool:
    return _env(name, "1" if default else "0").strip().lower() in ("1", "true", "yes", "on")


class Settings:
    """All runtime configuration comes from environment variables."""

    def __init__(self) -> None:
        # Security
        self.secret_key: str = _env("SECRET_KEY") or secrets.token_hex(32)
        self.api_keys: set[str] = {k.strip() for k in _env("API_KEYS").split(",") if k.strip()}
        self.cors_origins: list[str] = [o.strip() for o in _env("CORS_ORIGINS", "*").split(",") if o.strip()]

        # Public URL used when building signed links (falls back to the request host)
        self.public_base_url: str = _env("PUBLIC_BASE_URL").rstrip("/")

        # Optional egress proxy (http://, https://, socks5://). Use a residential
        # proxy if your host IP is flagged by YouTube or Instagram.
        self.proxy_url: str = _env("PROXY_URL")

        # yt-dlp / YouTube
        self.pot_base_url: str = _env("YTDLP_POT_BASE_URL", "http://127.0.0.1:4416")
        self.js_runtime: str = _env("YTDLP_JS_RUNTIME", "deno")
        self.youtube_clients: str = _env("YOUTUBE_CLIENTS", "mweb,tv_simply,web_safari,android_vr")
        self.cache_dir: str = _env("YTDLP_CACHE_DIR", "/tmp/yt-dlp-cache")
        self.impersonate: str = _env("IMPERSONATE_TARGET", "chrome")

        # Behaviour
        self.link_ttl: int = _int("LINK_TTL_SECONDS", 3600)
        self.info_cache_ttl: int = _int("INFO_CACHE_TTL", 300)
        self.max_concurrent_extractions: int = _int("MAX_CONCURRENT_EXTRACTIONS", 4)
        self.extract_timeout: int = _int("EXTRACT_TIMEOUT", 120)
        self.request_timeout: int = _int("REQUEST_TIMEOUT", 30)
        self.rate_limit_per_minute: int = _int("RATE_LIMIT_PER_MINUTE", 60)

        # Muxing
        self.ffmpeg: str = _env("FFMPEG_PATH", "ffmpeg")
        self.enable_mux: bool = _bool("ENABLE_MUX", True)

        self.user_agent: str = _env(
            "USER_AGENT",
            "Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 "
            "(KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36",
        )


settings = Settings()
