from __future__ import annotations


class ApiError(Exception):
    code = "error"
    status = 400

    def __init__(self, message: str = "", *, platform: str | None = None, detail=None) -> None:
        super().__init__(message or self.code)
        self.message = message or self.code
        self.platform = platform
        self.detail = detail

    def payload(self) -> dict:
        body = {"ok": False, "error": self.code, "message": self.message}
        if self.platform:
            body["platform"] = self.platform
        if self.detail:
            body["detail"] = self.detail
        return body


class UnsupportedUrl(ApiError):
    code = "unsupported_url"
    status = 400


class DownloadUnavailable(ApiError):
    """Raised whenever extraction fails. We never fall back to cookies or logins."""

    code = "download_unavailable"
    status = 422


class InvalidToken(ApiError):
    code = "invalid_token"
    status = 403


class UpstreamError(ApiError):
    code = "upstream_error"
    status = 502


class RateLimited(ApiError):
    code = "rate_limited"
    status = 429
