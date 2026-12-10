# Wabsyin Cookieless Downloader API

FastAPI project for resolving and streaming publicly accessible media links from YouTube, Instagram, and Pinterest. The API design in this project does not use account cookies or login credentials.

## Project structure

```text
wabsyin-api/
├── Dockerfile
├── docker-compose.yml
├── render.yaml
├── requirements.txt
├── start.sh
├── .dockerignore
├── .env.example
└── app/
    ├── __init__.py
    ├── config.py
    ├── errors.py
    ├── signing.py
    ├── httpc.py
    ├── media.py
    ├── cache.py
    ├── select.py
    ├── ytdlp_runner.py
    ├── stream.py
    ├── resolver.py
    ├── main.py
    └── providers/
        ├── __init__.py
        ├── youtube.py
        ├── instagram.py
        └── pinterest.py
```

## Run with Docker Compose

1. Review `docker-compose.yml` and replace the sample `SECRET_KEY` and `API_KEYS` values with strong, unique values.
2. Build and start the service:

   ```bash
   docker compose up --build -d
   ```
3. Check health:

   ```bash
   curl http://localhost:8000/health
   ```
4. Open the interactive API documentation at `http://localhost:8000/docs`.

The sample Compose configuration publishes port `8000`. API routes under `/api/` require the `X-API-Key` header when `API_KEYS` contains one or more keys.

## Run locally (without Docker)

Use Python 3.12, install the packages from `requirements.txt`, and ensure the required external tools are available: FFmpeg, Node.js 22 or newer, Deno, and the bgutil PO-token provider service. Start the provider and then run:

```bash
uvicorn app.main:app --host 0.0.0.0 --port 8000
```

The included `start.sh` starts the PO-token provider and Uvicorn together inside the supplied Docker image.

## API endpoints

- `GET /health` — service component health.
- `GET /api/v1/info?url=...` — metadata and signed links for available media variants.
- `GET /api/v1/download?url=...&quality=best` — resolve and stream a selected quality.
- `GET /api/v1/file?t=...` — stream a previously signed link; supports byte ranges for direct streams.

Supported quality values include `best`, `worst`, `audio`, `2160`, `1440`, `1080`, `720`, `480`, `360`, and `240`.

## Important notes

- Only public content that the requester is permitted to download should be accessed. Respect platform terms, creators' rights, and applicable law.
- Private, login-gated, age-restricted, paid, or otherwise unavailable media is not supported.
- Platform extraction behaviour can change, and cloud-host IP restrictions may cause requests to fail.
- Set a stable, random `SECRET_KEY` in production. Rotating it invalidates previously issued signed links.
- Replace sample API keys and restrict `CORS_ORIGINS` to the frontend origin before public deployment.
- Do not expose `.env` files, API keys, or secret values in a public repository.

## Source extraction note

The files were separated from the supplied Markdown guide. Three obvious formatting corruptions in the source code blocks were repaired: one tuple index in `app/cache.py`, one list lookup in `app/providers/pinterest.py`, and indentation around an exception handler in `app/stream.py`. Python syntax and shell syntax checks were run; the service has not been tested against live platform endpoints.
