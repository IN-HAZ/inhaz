import Echo from "laravel-echo";
import Pusher from "pusher-js";
import { API_HOST, apiClient } from "./client";

(globalThis as any).Pusher = Pusher;

let echoInstance: Echo<any> | null = null;

/**
 * Laravel Reverb client (Pusher protocol).
 *
 * - Host defaults to the API host (same LAN IP), port to the infra
 *   REVERB_PORT (8080) — override with EXPO_PUBLIC_PUSHER_HOST/PORT.
 * - Private-channel auth goes through `apiClient`, so the *current* Sanctum
 *   token is used at subscribe time (the old static header froze the token
 *   that existed when Echo was first created, i.e. none before login).
 */
export const getEcho = (): Echo<any> | null => {
  if (echoInstance) return echoInstance;

  const host =
    process.env.EXPO_PUBLIC_PUSHER_HOST ??
    API_HOST.replace(/^https?:\/\//, "").split(":")[0];
  const port = process.env.EXPO_PUBLIC_PUSHER_PORT
    ? parseInt(process.env.EXPO_PUBLIC_PUSHER_PORT, 10)
    : 8080;
  const tls = (process.env.EXPO_PUBLIC_PUSHER_SCHEME ?? "http") === "https";

  try {
    echoInstance = new Echo({
      broadcaster: "reverb",
      key: process.env.EXPO_PUBLIC_PUSHER_APP_KEY ?? "inhaz-key",
      wsHost: host,
      wsPort: port,
      wssPort: port,
      forceTLS: tls,
      enabledTransports: ["ws", "wss"],
      authorizer: (channel: { name: string }) => ({
        authorize: (socketId: string, callback: (error: Error | null, data: any) => void) => {
          apiClient
            .post("/broadcasting/auth", { socket_id: socketId, channel_name: channel.name })
            .then((res) => callback(null, res.data))
            .catch((err) => callback(err instanceof Error ? err : new Error(String(err)), null));
        },
      }),
    });
    return echoInstance;
  } catch (e) {
    console.warn("Failed to initialize Echo WebSocket client", e);
    return null;
  }
};

export const disconnectEcho = () => {
  if (echoInstance) {
    echoInstance.disconnect();
    echoInstance = null;
  }
};
