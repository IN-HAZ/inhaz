import { useState } from "react";
import { View, Text, TouchableOpacity, Alert, DevSettings } from "react-native";
import { useRouter } from "expo-router";
import { useTranslation } from "react-i18next";
import { ArrowLeft, Check } from "lucide-react-native";
import { LANGUAGES, setAppLanguage, type AppLanguage } from "@/lib/i18n";

/** US-1002 — language & region settings. */
export default function LanguageScreen() {
  const router = useRouter();
  const { t, i18n } = useTranslation();
  const [busy, setBusy] = useState(false);

  const choose = async (lang: AppLanguage) => {
    if (busy || lang === i18n.language) return;
    setBusy(true);
    const { needsReload } = await setAppLanguage(lang);
    setBusy(false);
    if (needsReload) {
      Alert.alert(t("language.title"), t("language.restart"), [
        { text: "OK", onPress: () => (__DEV__ ? DevSettings.reload() : undefined) },
      ]);
    }
  };

  return (
    <View className="flex-1 bg-gray-50">
      <View className="flex-row items-center gap-3 px-6 pt-14 pb-4 bg-white border-b border-gray-100">
        <TouchableOpacity onPress={() => router.back()} className="w-10 h-10 items-center justify-center">
          <ArrowLeft size={22} color="#1F2937" />
        </TouchableOpacity>
        <Text className="text-lg font-bold text-gray-900">{t("language.title")}</Text>
      </View>
      <Text className="text-gray-500 px-6 py-4">{t("language.subtitle")}</Text>
      <View className="mx-4 bg-white rounded-2xl border border-gray-100 overflow-hidden">
        {LANGUAGES.map((lang, i) => (
          <TouchableOpacity
            key={lang}
            onPress={() => choose(lang)}
            className={`flex-row items-center px-4 py-4 ${i > 0 ? "border-t border-gray-100" : ""}`}
          >
            <Text className="flex-1 text-[15px] text-gray-900">{t(`language.${lang}`)}</Text>
            {i18n.language === lang && <Check size={18} color="#7928CA" />}
          </TouchableOpacity>
        ))}
      </View>
    </View>
  );
}
