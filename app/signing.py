from __future__ import annotations

import base64
import hashlib
import hmac
import json
import time
import zlib

from .config import settings
from .errors import InvalidToken


def _b64e(raw: bytes) -> str:
    return base64.urlsafe_b64encode(raw).decode("ascii").rstrip("=")


def _b64d(text: str) -> bytes:
    padding = "=" * (-len(text) % 4)
    return base64.urlsafe_b64decode(text + padding)


def sign(payload: dict, ttl: int | None = None) -> str:
    data = dict(payload)
    data["exp"] = int(time.time()) + int(ttl or settings.link_ttl)
    raw = json.dumps(data, separators=(",", ":")).encode("utf-8")
    body = _b64e(zlib.compress(raw, 9))
    mac = hmac.new(settings.secret_key.encode("utf-8"), body.encode("ascii"), hashlib.sha256).digest()
    return f"{body}.{_b64e(mac)}"


def verify(token: str) -> dict:
    try:
        body, mac = token.split(".", 1)
        expected = hmac.new(
            settings.secret_key.encode("utf-8"), body.encode("ascii"), hashlib.sha256
        ).digest()
        if not hmac.compare_digest(_b64d(mac), expected):
            raise InvalidToken("Signature mismatch")
        data = json.loads(zlib.decompress(_b64d(body)))
    except InvalidToken:
        raise
    except Exception as exc:  # malformed token
        raise InvalidToken("Malformed token") from exc

    if int(data.get("exp", 0)) < int(time.time()):
        raise InvalidToken("Link expired, request a fresh one")
    return data
