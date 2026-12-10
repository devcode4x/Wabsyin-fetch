from __future__ import annotations

from .cache import TTLCache
from .config import settings
from .errors import UnsupportedUrl
from .providers import instagram, pinterest, youtube

PROVIDERS = (youtube, instagram, pinterest)
_cache = TTLCache(settings.info_cache_ttl)


def detect(url: str):
    url = (url or "").strip()
    if not url.lower().startswith(("http://", "https://")):
        url = "https://" + url
    for provider in PROVIDERS:
        if provider.matches(url):
            return provider, url
    raise UnsupportedUrl("Only YouTube, Instagram and Pinterest links are supported")


async def resolve(url: str, *, use_cache: bool = True) -> dict:
    provider, normalized = detect(url)
    key = f"{provider.PLATFORM}:{normalized}"
    if use_cache:
        cached = await _cache.get(key)
        if cached:
            return cached
    result = await provider.extract(normalized)
    await _cache.set(key, result)
    return result
