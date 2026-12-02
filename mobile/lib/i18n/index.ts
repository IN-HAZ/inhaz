import i18n from "i18next";
import { initReactI18next } from "react-i18next";
import { I18nManager } from "react-native";
import * as Localization from "expo-localization";
import AsyncStorage from "@react-native-async-storage/async-storage";
import fr from "@/assets/locales/fr.json";
import ar from "@/assets/locales/ar.json";
import en from "@/assets/locales/en.json";
import { apiClient } from "@/lib/api/client";

export type AppLanguage = "fr" | "ar" | "en";
export const LANGUAGES: AppLanguage[] = ["fr", "ar", "en"];
const STORAGE_KEY = "inhaz.language";

/** US-1001 — fr default/fallback, ar (RTL), en. */
i18n.use(initReactI18next).init({
  resources: { fr: { translation: fr }, ar: { translation: ar }, en: { translation: en } },
  lng: "fr",
  fallbackLng: "fr",
  interpolation: { escapeValue: false },
  returnNull: false,
});

const applyApiLanguage = (lang: AppLanguage) => {
  // US-1003: backend localizes messages from Accept-Language.
  apiClient.defaults.headers.common["Accept-Language"] = lang;
};

/** Stored choice → device language (if supported) → fr. Call once at boot. */
export async function initLanguage(): Promise<AppLanguage> {
  const stored = (await AsyncStorage.getItem(STORAGE_KEY).catch(() => null)) as AppLanguage | null;
  const device = Localization.getLocales()[0]?.languageCode as AppLanguage | undefined;
  const lang: AppLanguage = stored && LANGUAGES.includes(stored) ? stored : device && LANGUAGES.includes(device) ? device : "fr";
  await i18n.changeLanguage(lang);
  applyApiLanguage(lang);
  syncRtl(lang);
  return lang;
}

/** True when the layout direction must flip (needs an app reload). */
export function syncRtl(lang: AppLanguage): boolean {
  const rtl = lang === "ar";
  I18nManager.allowRTL(rtl);
  if (I18nManager.isRTL !== rtl) {
    I18nManager.forceRTL(rtl);
    return true;
  }
  return false;
}

/**
 * US-1002 — switch language: persists locally, informs the API, and
 * reports whether a reload is needed to flip LTR/RTL.
 */
export async function setAppLanguage(lang: AppLanguage): Promise<{ needsReload: boolean }> {
  await i18n.changeLanguage(lang);
  await AsyncStorage.setItem(STORAGE_KEY, lang).catch(() => {});
  applyApiLanguage(lang);
  apiClient.put("/me", { locale: lang }).catch(() => {}); // persisted server-side when logged in
  return { needsReload: syncRtl(lang) };
}

export default i18n;
