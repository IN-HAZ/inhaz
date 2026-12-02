import { apiClient } from "./client";
import { USE_MOCK } from "./config";
import { mockNearbyDrivers } from "./mock";
import type { NearbyDriver } from "./mock/types";
import type { User } from "@/lib/store/auth";

export interface DashboardSummaryResponse {
  is_online: boolean;
  today_earnings_mad: number;
  commission_balance_mad: number;
  max_driver_debt_mad?: number;
  completed_trips_today: number;
  active_trip_id?: number | null;
  driver_status: string;
}

export interface ToggleOnlineResponse {
  message: string;
  is_online: boolean;
}

export interface DriverProfileItem {
  id: number;
  status: string;
  approved_at: string | null;
  rejection_reason: string | null;
  vehicle: {
    brand: string;
    model: string;
    registration_number: string;
    /** Backend column is ticket B6; sent as an extra field, not returned yet. */
    color?: string;
  } | null;
  documents: { id: number; type: string; status: string }[];
}

export interface GeoRegion {
  latitude: number;
  longitude: number;
  radiusKm?: number;
}

/**
 * Driver API (W6 §6.3). Owns the driver persona calls — screens never touch
 * `apiClient` directly. `nearbyDrivers` is mock-backed until the backend
 * ships the nearby endpoint (Phase B).
 */
export interface LedgerEntry {
  type: "commission" | "settlement";
  id: string;
  trip_id: number | null;
  amount: number;
  gross?: number;
  rate?: number;
  reference?: string;
  at: string | null;
}

export interface DriverLedger {
  balance_due: number;
  max_debt: number;
  rate_percent: number;
  blocked: boolean;
  gross_earnings: number;
  entries: LedgerEntry[];
}

export const driverApi = {
  /** US-602 — commission ledger. */
  getLedger: async (): Promise<DriverLedger> => {
    const response = await apiClient.get<DriverLedger>("/driver/ledger");
    return response.data;
  },

  getDashboardSummary: async (): Promise<DashboardSummaryResponse> => {
    const response = await apiClient.get<DashboardSummaryResponse>(
      "/driver/dashboard-summary"
    );
    return response.data;
  },

  toggleOnline: async (): Promise<ToggleOnlineResponse> => {
    const response = await apiClient.post<ToggleOnlineResponse>(
      "/driver/toggle-online"
    );
    return response.data;
  },

  updateLocation: async (
    latitude: number,
    longitude: number,
    extra?: { heading?: number | null; speed?: number | null }
  ): Promise<{ active_trip_id?: number | null }> => {
    const response = await apiClient.post("/driver/location", {
      latitude,
      longitude,
      heading: extra?.heading != null && extra.heading >= 0 ? extra.heading : undefined,
      speed: extra?.speed != null && extra.speed >= 0 ? extra.speed : undefined,
    });
    return response.data;
  },

  /** Submit the driver application; returns the created driver_profile. */
  apply: async (): Promise<{ user?: User; driver_profile: DriverProfileItem }> => {
    const response = await apiClient.post<{
      user?: User;
      driver_profile: DriverProfileItem;
    }>("/driver/apply");
    return response.data;
  },

  /** Full driver profile (vehicle + documents + status). */
  getProfile: async (): Promise<DriverProfileItem> => {
    const response = await apiClient.get<{ driver_profile: DriverProfileItem }>(
      "/driver/profile"
    );
    return response.data.driver_profile;
  },

  saveVehicle: async (vehicle: {
    brand: string;
    model: string;
    registration_number: string;
    /** Extra field — backend `color` column is ticket B6 (ignored for now). */
    color?: string;
  }): Promise<{ brand: string; model: string; registration_number: string; color?: string }> => {
    const response = await apiClient.post<{ vehicle: DriverProfileItem["vehicle"] }>(
      "/driver/vehicle",
      vehicle
    );
    return response.data.vehicle!;
  },

  /**
   * Drivers near a point (map markers, W9). Mock-backed until the backend
   * ships `GET /driver/nearby` (Phase B); the real branch stays empty so
   * nothing breaks with the flag off.
   */
  nearbyDrivers: async (region?: GeoRegion): Promise<NearbyDriver[]> => {
    if (USE_MOCK) {
      return mockNearbyDrivers(region);
    }
    const params = region
      ? { latitude: region.latitude, longitude: region.longitude, radius_km: region.radiusKm }
      : undefined;
    const response = await apiClient.get<{ drivers: NearbyDriver[] }>("/drivers/nearby", { params });
    return response.data.drivers;
  },
};