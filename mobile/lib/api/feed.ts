import { USE_MOCK } from "./config";
import { getEcho } from "./echo";
import { subscribeMockFeed } from "./mock";
import type { FeedEvent, FeedEventType } from "./mock/types";

export type { FeedEvent, FeedEventType };

export type FeedHandler = (event: FeedEvent) => void;

/**
 * Live in-app event feed (W6 §6.5): `private-drivers.feed` on Reverb, event
 * `feed.event` (new_request / request_claimed / request_cancelled).
 */
export function subscribeLiveFeed(handler: FeedHandler): () => void {
  if (USE_MOCK) {
    return subscribeMockFeed(handler);
  }
  const echo = getEcho();
  if (!echo) return () => {};

  const channel = echo.private("drivers.feed");
  channel.listen(".feed.event", (event: FeedEvent) => handler(event));
  return () => {
    channel.stopListening(".feed.event");
    echo.leave("drivers.feed");
  };
}