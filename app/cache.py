from __future__ import annotations

import asyncio
import time


class TTLCache:
    def __init__(self, ttl: int, max_items: int = 512) -> None:
        self.ttl = ttl
        self.max_items = max_items
        self._data: dict[str, tuple[float, object]] = {}
        self._lock = asyncio.Lock()

    async def get(self, key: str):
        async with self._lock:
            entry = self._data.get(key)
            if not entry:
                return None
            expires, value = entry
            if expires < time.time():
                self._data.pop(key, None)
                return None
            return value

    async def set(self, key: str, value) -> None:
        async with self._lock:
            if len(self._data) >= self.max_items:
                oldest = sorted(self._data.items(), key=lambda kv: kv[1][0])[: self.max_items // 4]
                for k, _ in oldest:
                    self._data.pop(k, None)
            self._data[key] = (time.time() + self.ttl, value)


class RateLimiter:
    """Fixed-window per-IP limiter, good enough for a single container."""

    def __init__(self, per_minute: int) -> None:
        self.per_minute = per_minute
        self._hits: dict[str, tuple[int, int]] = {}
        self._lock = asyncio.Lock()

    async def check(self, key: str) -> bool:
        if self.per_minute <= 0:
            return True
        window = int(time.time() // 60)
        async with self._lock:
            slot, count = self._hits.get(key, (window, 0))
            if slot != window:
                slot, count = window, 0
            count += 1
            self._hits[key] = (slot, count)
            if len(self._hits) > 10000:
                self._hits = {k: v for k, v in self._hits.items() if v[0] == window}
            return count <= self.per_minute
