import { useEffect, useRef } from "react";
import { getEcho } from "@/lib/api/echo";
import { USE_MOCK } from "@/lib/api/config";

type Handlers = Record<string, (payload: any) => void>;

/**
 * Subscribe to a private Reverb channel for the lifetime of a screen.
 *
 * `channel` is the name without the `private-` prefix (e.g. `trip.12`);
 * handler keys are the backend `broadcastAs()` names (e.g. `trip.status`).
 * Pass `null` to stay unsubscribed. Handlers may change between renders
 * without resubscribing. No-op in mock mode.
 */
export function useRealtimeChannel(channel: string | null, handlers: Handlers) {
  const handlersRef = useRef(handlers);
  handlersRef.current = handlers;
  const eventsKey = Object.keys(handlers).sort().join("|");

  useEffect(() => {
    if (!channel || USE_MOCK) return;
    const echo = getEcho();
    if (!echo) return;

    const sub = echo.private(channel);
    const events = eventsKey.split("|").filter(Boolean);
    // Leading dot = custom broadcastAs() name (no App\Events namespace).
    events.forEach((event) => sub.listen(`.${event}`, (payload: any) => handlersRef.current[event]?.(payload)));

    return () => {
      events.forEach((event) => sub.stopListening(`.${event}`));
      echo.leave(channel);
    };
  }, [channel, eventsKey]);
}
