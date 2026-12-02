import { apiClient } from './client';

export interface BrowseRequest {
  id: number;
  title: string | null;
  description: string | null;
  proposed_price: string | null;
  budget_min: string | null;
  budget_max: string | null;
  preferred_date: string | null;
  preferred_time_slot: string | null;
  package_weight: string | null;
  stops: {
    type: 'PICKUP' | 'DESTINATION';
    address: string | null;
    latitude: number | null;
    longitude: number | null;
  }[];
  offers_count: number;
  created_at: string;
}

export interface OfferRound {
  id: number;
  proposed_by: 'client' | 'driver';
  price: string;
  message: string | null;
  created_at: string;
}

export interface DriverPublicProfile {
  id: number;
  name: string | null;
  verified: boolean;
  member_since: string | null;
  rating_avg: number;
  rating_count: number;
  rating_breakdown: Record<string, number>;
  completed_trips: number;
  vehicle: { brand: string; model: string; type: string | null; photos: string[] } | null;
  recent_reviews: { score: number; comment: string; created_at: string }[];
}

export interface OfferItem {
  id: number;
  delivery_request_id?: number;
  status: string;
  /** US-403: whose turn it is to answer. */
  awaiting?: 'client' | 'driver';
  rounds?: OfferRound[];
  price: string;
  message: string | null;
  rejection_reason: string | null;
  driver: { id: number; name: string; phone: string } | null;
  created_at: string;
}

export interface Pagination {
  total: number;
  per_page: number;
  current_page: number;
  last_page: number;
}

export const offersApi = {
  browse: async (page = 1, params?: { search?: string; budget_min?: number; budget_max?: number }) => {
    const query = new URLSearchParams({ page: String(page) });
    if (params?.search) query.set('search', params.search);
    if (params?.budget_min) query.set('budget_min', String(params.budget_min));
    if (params?.budget_max) query.set('budget_max', String(params.budget_max));

    const response = await apiClient.get<{ requests: BrowseRequest[]; pagination: Pagination }>(
      `/requests/browse?${query.toString()}`
    );
    return response.data;
  },

  createOffer: async (requestId: number, price: number, message?: string) => {
    const response = await apiClient.post<{ message: string; offer: OfferItem }>(
      `/requests/${requestId}/offers`,
      { price, message }
    );
    return response.data;
  },

  listOffers: async (requestId: number) => {
    const response = await apiClient.get<{ offers: OfferItem[] }>(
      `/requests/${requestId}/offers`
    );
    return response.data;
  },

  acceptOffer: async (offerId: number) => {
    const response = await apiClient.post<{ message: string; offer: OfferItem; trip_id: number }>(
      `/offers/${offerId}/accept`
    );
    return response.data;
  },

  /** US-403 — counter-offer by whoever's turn it is (client or driver). */
  counterOffer: async (offerId: number, price: number, message?: string) => {
    const response = await apiClient.post<{ message: string; offer: OfferItem }>(
      `/offers/${offerId}/counter`,
      { price, message }
    );
    return response.data;
  },

  /** The driver's own offer on a request (null if none). */
  myOffer: async (requestId: number) => {
    const response = await apiClient.get<{ offer: OfferItem | null }>(`/requests/${requestId}/my-offer`);
    return response.data.offer;
  },

  withdrawOffer: async (offerId: number) => {
    const response = await apiClient.post<{ message: string; offer: OfferItem }>(`/offers/${offerId}/withdraw`);
    return response.data;
  },

  driverProfile: async (driverId: number) => {
    const response = await apiClient.get<{ driver: DriverPublicProfile }>(`/drivers/${driverId}/profile`);
    return response.data.driver;
  },

  rejectOffer: async (offerId: number, reason?: string) => {
    const response = await apiClient.post<{ message: string; offer: OfferItem }>(
      `/offers/${offerId}/reject`,
      { rejection_reason: reason }
    );
    return response.data;
  },
};
