import { View, Text, TouchableOpacity, ScrollView, ActivityIndicator } from "react-native";
import { useLocalSearchParams, useRouter } from "expo-router";
import { useQuery } from "@tanstack/react-query";
import { ArrowLeft } from "lucide-react-native";
import { contentApi, type ContentSlug } from "@/lib/api/content";
import { getErrorMessage } from "@/lib/api/errors";
import { Markdown } from "@/components/settings/Markdown";

/** US-901 / US-902 — privacy, terms, about (CMS-managed, offline fallback). */
export default function LegalPageScreen() {
  const { slug } = useLocalSearchParams<{ slug: ContentSlug }>();
  const router = useRouter();
  const { data, isLoading, error } = useQuery({
    queryKey: ["content", slug],
    queryFn: () => contentApi.page(slug),
    enabled: !!slug,
    staleTime: 60 * 60 * 1000,
  });

  return (
    <View className="flex-1 bg-white">
      <View className="flex-row items-center gap-3 px-6 pt-14 pb-4 border-b border-gray-100">
        <TouchableOpacity onPress={() => router.back()} className="w-10 h-10 items-center justify-center">
          <ArrowLeft size={22} color="#1F2937" />
        </TouchableOpacity>
        <Text className="text-lg font-bold text-gray-900 flex-1" numberOfLines={1}>{data?.title ?? ""}</Text>
      </View>
      {isLoading ? (
        <View className="flex-1 items-center justify-center"><ActivityIndicator color="#7928CA" /></View>
      ) : error || !data ? (
        <Text className="text-center text-gray-500 mt-10 px-6">{getErrorMessage(error)}</Text>
      ) : (
        <ScrollView contentContainerStyle={{ padding: 24, paddingBottom: 48 }}>
          {data.offline && <Text className="text-xs text-amber-600 mb-3">Hors ligne — version résumée.</Text>}
          <Markdown source={data.body_markdown} rtl={data.rtl} />
          {data.updated_at && (
            <Text className="text-xs text-gray-400 mt-6">Mis à jour le {new Date(data.updated_at).toLocaleDateString()}</Text>
          )}
        </ScrollView>
      )}
    </View>
  );
}
