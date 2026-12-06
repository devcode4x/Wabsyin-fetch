import { DurableObject } from "cloudflare:workers";

const INACTIVITY_TIMEOUT_MS = 15 * 60 * 1000;
const APACHE_PORT = 80;

export class Backend extends DurableObject {
  constructor(ctx, env) {
    super(ctx, env);

    this.ctx = ctx;
    this.env = env;
    this.starting = undefined;
  }

  async fetch(request) {
    this.starting ??= this.startAndWaitForApache().finally(() => {
      this.starting = undefined;
    });

    await this.starting;

    const url = new URL(request.url);
    url.protocol = "http:";
    url.host = "container";

    const headers = new Headers(request.headers);
    headers.delete("host");

    const forwardedRequest = new Request(url, {
      method: request.method,
      headers,
      body:
        request.method === "GET" || request.method === "HEAD"
          ? undefined
          : request.body,
      redirect: "manual"
    });

    return this.ctx.container
      .getTcpPort(APACHE_PORT)
      .fetch(forwardedRequest);
  }

  async startAndWaitForApache() {
    const container = this.ctx.container;

    if (!container.running) {
      container.start({
        image: container.images.base,

        // yt-dlp, PHP and FFmpeg need more than the 256 MiB lite instance.
        instance: "basic",

        // Required because the downloader contacts YouTube,
        // Instagram and other external platforms.
        enableInternet: true,

        env: {
          APP_NAME: "WABSYIN DOWNLOADER",
          APP_ENV: "production",
          APP_DEBUG: "false",

          API_KEY_ENABLED: this.env.WABSYIN_API_KEY
            ? "true"
            : "false",

          API_KEYS: this.env.WABSYIN_API_KEY
            ? String(this.env.WABSYIN_API_KEY)
            : "",

          RATE_LIMIT_ENABLED: "true",
          RATE_LIMIT_REQUESTS: "60",
          RATE_LIMIT_WINDOW_SECONDS: "60",

          CACHE_DRIVER: "file",
          CACHE_TTL_SECONDS: "60",

          ENABLE_YTDLP: "true",
          YTDLP_BINARY: "/usr/local/bin/yt-dlp",
          YTDLP_TIMEOUT_SECONDS: "45",

          HTTP_TIMEOUT_SECONDS: "15",
          HTTP_CONNECT_TIMEOUT_SECONDS: "7",

          MAX_RESPONSE_BYTES: "5242880",
          MAX_MEDIA_FILE_SIZE_BYTES: "524288000",

          CORS_ALLOW_ORIGIN: "*"
        }
      });
    }

    await container.setInactivityTimeout(INACTIVITY_TIMEOUT_MS);

    const port = container.getTcpPort(APACHE_PORT);
    let lastError;

    for (let attempt = 0; attempt < 120; attempt++) {
      try {
        const response = await port.fetch(
          "http://container/api/health",
          {
            signal: AbortSignal.timeout(1000)
          }
        );

        await response.body?.cancel();

        if (!response.ok) {
          throw new Error(
            `Health check returned HTTP ${response.status}`
          );
        }

        return;
      } catch (error) {
        lastError = error;
        await scheduler.wait(250);
      }
    }

    throw new Error(
      "WABSYIN container did not become ready on port 80",
      {
        cause: lastError
      }
    );
  }
}

export default {
  async fetch(request, env) {
    try {
      const instance = env.BACKEND.getByName("wabsyin-api");
      return await instance.fetch(request);
    } catch (error) {
      console.error("Container request failed", error);

      return Response.json(
        {
          success: false,
          error: {
            code: "container_unavailable",
            message: "The WABSYIN API container is unavailable."
          }
        },
        {
          status: 503,
          headers: {
            "Cache-Control": "no-store"
          }
        }
      );
    }
  }
};
