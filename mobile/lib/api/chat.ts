import { apiClient } from "./client";
import { fileUriToBlob } from "./files";

export interface ChatMessage {
  id: number;
  trip_id: number;
  sender_id: number;
  sender_name: string | null;
  content: string | null;
  photo_url: string | null;
  read_at: string | null;
  created_at: string;
}

/** US-503 — trip chat (`/trips/{id}/messages`). */
export const chatApi = {
  list: async (tripId: number): Promise<ChatMessage[]> => {
    const res = await apiClient.get<{ messages: ChatMessage[] }>(`/trips/${tripId}/messages`);
    return res.data.messages;
  },

  sendText: async (tripId: number, content: string): Promise<ChatMessage> => {
    const res = await apiClient.post<{ message: ChatMessage }>(`/trips/${tripId}/messages`, { content });
    return res.data.message;
  },

  sendPhoto: async (tripId: number, uri: string, name = "photo.jpg"): Promise<ChatMessage> => {
    const form = new FormData();
    if (uri.startsWith("data:") || uri.startsWith("blob:")) {
      form.append("photo", await fileUriToBlob(uri), name);
    } else {
      form.append("photo", { uri, name, type: "image/jpeg" } as unknown as Blob);
    }
    const res = await apiClient.post<{ message: ChatMessage }>(`/trips/${tripId}/messages`, form, {
      headers: { "Content-Type": undefined },
    });
    return res.data.message;
  },
};
