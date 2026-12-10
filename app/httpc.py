from __future__ import annotations

import httpx

from .config import settings

BROWSER_HEADERS = {
    "User-Agent": settings.user_agent,
    "Accept-Language": "en-US,en;q=0.9",
    "Accept": "text/html,application/xhtml+xml,application/xml;q=0.9,image/avif,image/webp,*/*;q=0.8",
    "Sec-Fetch-Dest": "document",
    "Sec-Fetch-Mode": "navigate",
    "Sec-Fetch-Site": "none",
    "Upgrade-Insecure-Requests": "1",
}

INSTAGRAM_API_HEADERS = {
    "User-Agent": settings.user_agent,
    "X-IG-App-ID": "936619743392459",
    "X-ASBD-ID": "359341",
    "X-IG-WWW-Claim": "0",
    "X-Requested-With": "XMLHttpRequest",
    "Accept": "*/*",
    "Accept-Language": "en-US,en;q=0.9",
    "Origin": "https://www.instagram.com",
    "Referer": "https://www.instagram.com/",
    "Sec-Fetch-Dest": "empty",
    "Sec-Fetch-Mode": "cors",
    "Sec-Fetch-Site": "same-origin",
}

PINTEREST_API_HEADERS = {
    "User-Agent": settings.user_agent,
    "X-Pinterest-PWS-Handler": "www/[username].js",
    "X-Requested-With": "XMLHttpRequest",
    "Accept": "application/json, text/javascript, */*; q=0.01",
    "Accept-Language": "en-US,en;q=0.9",
    "Referer": "https://www.pinterest.com/",
}


def new_client(headers: dict | None = None, *, timeout: float | None = None) -> httpx.AsyncClient:
    """An httpx client that never stores or sends cookies."""
    limits = httpx.Limits(max_connections=50, max_keepalive_connections=20)
    client = httpx.AsyncClient(
        headers=headers or BROWSER_HEADERS,
        follow_redirects=True,
        timeout=httpx.Timeout(timeout or settings.request_timeout, read=timeout or settings.request_timeout),
        proxy=settings.proxy_url or None,
        limits=limits,
        trust_env=False,
    )
    client.cookies.clear()
    return client
