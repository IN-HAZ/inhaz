import { useEffect, useState } from "react";
import { useQueryClient } from "@tanstack/react-query";
import * as Location from "expo-location";
import { queryKeys } from "@/lib/api/queryKeys";
import { driverApi } from "@/lib/api/driver";
import { useRealtimeChannel } from "./useRealtimeChannel";

export interface LiveDriverPosition {
  latitude: number;
  longitude: number;
  heading: number | null;
  recordedAt: string;
}

/**
 * US-501/US-502 — live trip updates over `private-trip.{id}`:
 * status changes refresh the trip; GPS pings update the driver marker.
 */
export function useTripRealtime(tripId: number | null) {
  const queryClient = useQueryClient();
  const [driverPosition, setDriverPosition] = useState<LiveDriverPosition | null>(null);

  useRealtimeChannel(tripId ? `trip.${tripId}` : null, {
    "trip.status": () => {
      if (!tripId) return;
      queryClient.invalidateQueries({ queryKey: queryKeys.trips.detail(tripId) });
      queryClient.invalidateQueries({ queryKey: queryKeys.trips.waypoints(tripId) });
      queryClient.invalidateQueries({ queryKey: ["trips"] });
    },
    "driver.location": (p: { latitude: number; longitude: number; heading: number | null; recorded_at: string }) =>
      setDriverPosition({ latitude: p.latitude, longitude: p.longitude, heading: p.heading, recordedAt: p.recorded_at }),
  });

  return { driverPosition };
}

/** Ping interval while a trip is active (spec 01 §2.3: ~5 s). */
const PING_MS = 5000;

/**
 * US-502 — driver side: while `active`, stream the foreground GPS position to
 * `POST /driver/location`, which relays it to the trip channel.
 */
export function useDriverLocationBroadcast(active: boolean) {
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    if (!active) return;
    let sub: Location.LocationSubscription | null = null;
    let cancelled = false;

    (async () => {
      const { status } = await Location.requestForegroundPermissionsAsync();
      if (status !== "granted") {
        setError("Localisation refusée : le client ne peut pas suivre la course.");
        return;
      }
      if (cancelled) return;
      sub = await Location.watchPositionAsync(
        { accuracy: Location.Accuracy.High, timeInterval: PING_MS, distanceInterval: 10 },
        (pos) => {
          driverApi
            .updateLocation(pos.coords.latitude, pos.coords.longitude, {
              heading: pos.coords.heading,
              speed: pos.coords.speed,
            })
            .catch(() => {});
        },
      );
    })();

    return () => {
      cancelled = true;
      sub?.remove();
    };
  }, [active]);

  return { error };
}
