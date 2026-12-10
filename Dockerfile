FROM python:3.12-slim-bookworm

ARG BGUTIL_VERSION=2.0.2
ARG DENO_VERSION=2.5.6

ENV PYTHONDONTWRITEBYTECODE=1 \
    PYTHONUNBUFFERED=1 \
    PIP_NO_CACHE_DIR=1 \
    DENO_INSTALL=/usr/local \
    YTDLP_CACHE_DIR=/tmp/yt-dlp-cache \
    YTDLP_JS_RUNTIME=deno \
    YTDLP_POT_BASE_URL=http://127.0.0.1:4416 \
    PORT=8000

RUN apt-get update && apt-get install -y --no-install-recommends \
    bash \
    build-essential \
    ca-certificates \
    curl \
    ffmpeg \
    git \
    gnupg \
    libcairo2-dev \
    libgif-dev \
    libjpeg62-turbo-dev \
    libpango1.0-dev \
    librsvg2-dev \
    pkg-config \
    unzip \
    && curl -fsSL https://deb.nodesource.com/setup_22.x | bash - \
    && apt-get install -y --no-install-recommends nodejs \
    && rm -rf /var/lib/apt/lists/*

RUN curl -fsSL \
    "https://github.com/denoland/deno/releases/download/v${DENO_VERSION}/deno-x86_64-unknown-linux-gnu.zip" \
    -o /tmp/deno.zip \
    && unzip /tmp/deno.zip -d /usr/local/bin \
    && chmod +x /usr/local/bin/deno \
    && rm /tmp/deno.zip \
    && deno --version \
    && node --version

RUN git clone \
    --depth 1 \
    --single-branch \
    --branch "${BGUTIL_VERSION}" \
    https://github.com/Brainicism/bgutil-ytdlp-pot-provider.git \
    /opt/bgutil \
    && cd /opt/bgutil/server \
    && npm ci \
    && npx tsc \
    && npm cache clean --force \
    && rm -rf /opt/bgutil/.git

WORKDIR /app

COPY requirements.txt /app/requirements.txt

RUN python -m pip install --upgrade pip setuptools wheel \
    && python -m pip install -r /app/requirements.txt

COPY app /app/app
COPY start.sh /app/start.sh

RUN chmod +x /app/start.sh \
    && mkdir -p /tmp/yt-dlp-cache \
    && useradd --create-home --uid 10001 apiuser \
    && chown -R apiuser:apiuser /app /tmp/yt-dlp-cache /opt/bgutil

USER apiuser

EXPOSE 8000

HEALTHCHECK --interval=30s --timeout=5s --start-period=30s --retries=3 \
    CMD curl -fsS "http://127.0.0.1:${PORT}/health" || exit 1

CMD ["/app/start.sh"]
