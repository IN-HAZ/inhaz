import { apiClient } from "./client";
import { FALLBACK_PAGES } from "@/lib/content/fallback";

export type ContentSlug = "privacy" | "terms" | "about";

export interface ContentPage {
  slug: ContentSlug;
  title: string;
  body_markdown: string;
  locale: string;
  rtl: boolean;
  updated_at: string | null;
  offline?: boolean;
}

export interface FaqItem {
  id: string;
  category: string;
  question: string;
  answer: string;
}

/** EPIC-09 — public content; falls back to the bundled copy when offline. */
export const contentApi = {
  page: async (slug: ContentSlug): Promise<ContentPage> => {
    try {
      const res = await apiClient.get<ContentPage>(`/content/${slug}`);
      return res.data;
    } catch (e: any) {
      if (e?.response?.status && e.response.status !== 404) throw e;
      if (e?.response?.status === 404 && !FALLBACK_PAGES[slug]) throw e;
      return { ...FALLBACK_PAGES[slug], offline: true };
    }
  },

  faq: async (): Promise<{ rtl: boolean; items: FaqItem[] }> => {
    const res = await apiClient.get<{ rtl: boolean; items: FaqItem[] }>("/faq");
    return res.data;
  },
};
