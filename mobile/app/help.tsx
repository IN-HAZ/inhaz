import { useMemo, useState } from "react";
import { View, Text, TouchableOpacity, ScrollView, ActivityIndicator, TextInput, Linking } from "react-native";
import { useRouter } from "expo-router";
import { useQuery } from "@tanstack/react-query";
import { ArrowLeft, ChevronDown, ChevronUp, MessageCircle } from "lucide-react-native";
import { contentApi } from "@/lib/api/content";
import { getErrorMessage } from "@/lib/api/errors";

const SUPPORT_WHATSAPP = process.env.EXPO_PUBLIC_SUPPORT_WHATSAPP ?? "";

/** US-903 — help centre: searchable FAQ by category + contact support. */
export default function HelpScreen() {
  const router = useRouter();
  const [open, setOpen] = useState<string | null>(null);
  const [query, setQuery] = useState("");
  const { data, isLoading, error } = useQuery({ queryKey: ["faq"], queryFn: contentApi.faq, staleTime: 60 * 60 * 1000 });

  const groups = useMemo(() => {
    const q = query.trim().toLowerCase();
    const items = (data?.items ?? []).filter((i) => !q || i.question.toLowerCase().includes(q) || i.answer.toLowerCase().includes(q));
    return items.reduce<Record<string, typeof items>>((acc, i) => ((acc[i.category] ??= []).push(i), acc), {});
  }, [data, query]);

  return (
    <View className="flex-1 bg-gray-50">
      <View className="flex-row items-center gap-3 px-6 pt-14 pb-4 bg-white border-b border-gray-100">
        <TouchableOpacity onPress={() => router.back()} className="w-10 h-10 items-center justify-center">
          <ArrowLeft size={22} color="#1F2937" />
        </TouchableOpacity>
        <Text className="text-lg font-bold text-gray-900">Aide & FAQ</Text>
      </View>
      <ScrollView contentContainerStyle={{ padding: 20, paddingBottom: 48 }}>
        <TextInput
          value={query}
          onChangeText={setQuery}
          placeholder="Rechercher une question…"
          placeholderTextColor="#9CA3AF"
          className="bg-white border border-gray-200 rounded-xl px-4 py-3 text-sm mb-4"
        />
        {isLoading ? (
          <ActivityIndicator color="#7928CA" />
        ) : error ? (
          <Text className="text-center text-gray-500">{getErrorMessage(error)}</Text>
        ) : Object.keys(groups).length === 0 ? (
          <Text className="text-center text-gray-400">Aucun résultat.</Text>
        ) : (
          Object.entries(groups).map(([category, items]) => (
            <View key={category} className="mb-5">
              <Text className="text-xs font-semibold text-gray-400 uppercase mb-2">{category}</Text>
              <View className="bg-white rounded-2xl border border-gray-100 overflow-hidden">
                {items.map((item, idx) => (
                  <TouchableOpacity
                    key={item.id}
                    onPress={() => setOpen(open === item.id ? null : item.id)}
                    className={`px-4 py-3 ${idx > 0 ? "border-t border-gray-100" : ""}`}
                  >
                    <View className="flex-row items-center gap-2">
                      <Text className="flex-1 text-gray-900 font-medium" style={{ textAlign: data?.rtl ? "right" : "left" }}>{item.question}</Text>
                      {open === item.id ? <ChevronUp size={16} color="#6B7280" /> : <ChevronDown size={16} color="#6B7280" />}
                    </View>
                    {open === item.id && <Text className="text-gray-600 mt-2 leading-5" style={{ textAlign: data?.rtl ? "right" : "left" }}>{item.answer}</Text>}
                  </TouchableOpacity>
                ))}
              </View>
            </View>
          ))
        )}
        {!!SUPPORT_WHATSAPP && (
          <TouchableOpacity
            onPress={() => Linking.openURL(`https://wa.me/${SUPPORT_WHATSAPP.replace(/\D/g, "")}`)}
            className="flex-row items-center justify-center gap-2 bg-primary-800 py-4 rounded-xl mt-2"
          >
            <MessageCircle size={18} color="white" />
            <Text className="text-white font-bold">Contacter le support</Text>
          </TouchableOpacity>
        )}
      </ScrollView>
    </View>
  );
}
