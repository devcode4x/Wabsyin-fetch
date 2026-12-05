# WABSYIN Downloader

Universal Media Downloader REST API built with PHP 8.3, Slim Framework, Guzzle, Docker, optional Redis cache, FFmpeg, and optional no-cookie `yt-dlp` extraction.

## Important policy

This API is for public and authorized media only.

It does not:

- use browser cookies
- require `cookies.txt`
- require user login sessions
- bypass private accounts
- bypass paywalls
- bypass DRM
- fake unsupported download links

Some platforms do not provide official public direct-download APIs. For those platforms, WABSYIN returns metadata where available and a structured unsupported error when direct media extraction is not possible.

Optional `yt-dlp` support can be enabled for public/authorized media extraction:

```env
ENABLE_YTDLP=true
```

## Supported platform detection

- YouTube
- YouTube Shorts
- YouTube Community Posts
- Instagram
- Instagram Reels
- Instagram Posts
- Facebook
- Facebook Reels
- TikTok
- Pinterest
- Twitter/X
- Reddit
- Threads

## Endpoints

### GET /

API information.

### GET /api/health

Health check.

Example:

```bash
curl http://localhost:8080/api/health
```

### GET /api/platforms

Supported platforms.

Example:

```bash
curl http://localhost:8080/api/platforms
```

### GET /api/info?url=

Extract metadata.

Example:

```bash
curl "http://localhost:8080/api/info?url=https://www.youtube.com/watch?v=dQw4w9WgXcQ"
```

### GET /api/download?url=

Return authorized direct download information if available.

Example:

```bash
curl "http://localhost:8080/api/download?url=https://www.youtube.com/watch?v=dQw4w9WgXcQ"
```

Optional query parameters:

- `quality=720p`
- `format_id=22`

### GET /api/thumbnail?url=

Return thumbnail information.

Example:

```bash
curl "http://localhost:8080/api/thumbnail?url=https://www.youtube.com/watch?v=dQw4w9WgXcQ"
```

## Installation without Docker

```bash
composer install
cp .env.example .env
php -S 0.0.0.0:8080 -t public
```

Open:

```text
http://localhost:8080
```

## Installation with Docker

```bash
cp .env.example .env
docker compose up --build
```

Open:

```text
http://localhost:8080
```

## Enable API key authentication

In `.env`:

```env
API_KEY_ENABLED=true
API_KEYS=my-secret-key,my-second-secret-key
```

Request:

```bash
curl -H "X-API-Key: my-secret-key" http://localhost:8080/api/health
```

or:

```bash
curl -H "Authorization: Bearer my-secret-key" http://localhost:8080/api/health
```

## Enable Redis cache

```env
CACHE_DRIVER=redis
REDIS_URL=tcp://redis:6379
```

For local non-Docker use:

```env
REDIS_URL=tcp://127.0.0.1:6379
```

## Enable no-cookie yt-dlp public extraction

```env
ENABLE_YTDLP=true
YTDLP_BINARY=/usr/local/bin/yt-dlp
```

The Dockerfile installs `yt-dlp` automatically.

This still does not use cookies or login sessions. If the platform requires login, the API returns an unsupported or unavailable response.

## Example successful info response

```json
{
  "success": true,
  "platform": "youtube",
  "content_type": "video",
  "url": "https://www.youtube.com/watch?v=dQw4w9WgXcQ",
  "title": "Example Title",
  "author": {
    "name": "Creator",
    "username": "CreatorID",
    "url": "https://www.youtube.com/@creator",
    "avatar": null
  },
  "thumbnail": "https://i.ytimg.com/vi/example/hqdefault.jpg",
  "duration": 120,
  "description": "Example description",
  "formats": [
    {
      "format_id": "22",
      "ext": "mp4",
      "mime_type": null,
      "quality": "720p",
      "width": 1280,
      "height": 720,
      "fps": 30,
      "tbr": 1500,
      "abr": 128,
      "file_size": 25000000,
      "has_audio": true,
      "has_video": true,
      "is_direct": true
    }
  ],
  "images": [],
  "download_url": null,
  "file_size": null,
  "error": null
}
```

## Example unsupported response

```json
{
  "success": false,
  "platform": "instagram",
  "content_type": "reel",
  "url": "https://www.instagram.com/reel/example/",
  "title": null,
  "author": null,
  "thumbnail": null,
  "duration": null,
  "description": null,
  "formats": [],
  "images": [],
  "download_url": null,
  "file_size": null,
  "error": "Instagram public metadata/download extraction is unavailable for this URL without login, cookies, or an authorized API token."
}
```

## Security features

- URL validation
- HTTP/HTTPS only
- SSRF protection
- DNS private/reserved IP blocking
- rate limiting
- API key authentication option
- request timeouts
- response size configuration
- no cookie support
- no browser login support
- no shell interpolation
- temporary storage directories
- structured JSON errors

## Production notes

Recommended production values:

```env
APP_ENV=production
APP_DEBUG=false
API_KEY_ENABLED=true
RATE_LIMIT_ENABLED=true
CACHE_DRIVER=redis
ENABLE_YTDLP=false
```

Only enable `ENABLE_YTDLP=true` if your use case is limited to public/authorized media and your legal/compliance review approves it.
```

## Quick test commands

```bash
composer install
cp .env.example .env
php -S 0.0.0.0:8080 -t public
```

```bash
curl http://localhost:8080/
curl http://localhost:8080/api/health
curl http://localhost:8080/api/platforms
curl "http://localhost:8080/api/info?url=https://www.youtube.com/watch?v=dQw4w9WgXcQ"
curl "http://localhost:8080/api/thumbnail?url=https://www.youtube.com/watch?v=dQw4w9WgXcQ"
```

## Notes for extension

To add a new platform:

1. Create a new adapter in `app/Adapters`.
2. Implement `AdapterInterface`.
3. Add it to `PlatformDetector`.
4. Return `MediaInfo` with real metadata or a structured unsupported response.
5. Never return fake media URLs.
