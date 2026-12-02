import { apiClient } from "./client";

export interface SavedAddress {
  id: string;
  label: string;
  address: string;
  latitude: number;
  longitude: number;
}

/** US-304 — address book. */
export const addressesApi = {
  list: async (): Promise<SavedAddress[]> => (await apiClient.get<{ addresses: SavedAddress[] }>("/addresses")).data.addresses,
  create: async (a: Omit<SavedAddress, "id">): Promise<SavedAddress> =>
    (await apiClient.post<{ address: SavedAddress }>("/addresses", a)).data.address,
  remove: async (id: string): Promise<void> => {
    await apiClient.delete(`/addresses/${id}`);
  },
};
