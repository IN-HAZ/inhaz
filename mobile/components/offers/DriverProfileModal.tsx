import { Modal, View, Text, TouchableOpacity, ScrollView, ActivityIndicator, Image } from "react-native";
import { useQuery } from "@tanstack/react-query";
import { BadgeCheck, Star, X } from "lucide-react-native";
import { offersApi } from "@/lib/api/offers";

/** US-403 §4.3 — full driver profile before accepting / countering. */
export function DriverProfileModal({ driverId, onClose }: { driverId: number | null; onClose: () => void }) {
  const { data, isLoading } = useQuery({
    queryKey: ["drivers", "profile", driverId],
    queryFn: () => offersApi.driverProfile(driverId!),
    enabled: driverId != null,
  });

  const max = data ? Math.max(1, ...Object.values(data.rating_breakdown)) : 1;

  return (
    <Modal visible={driverId != null} animationType="slide" onRequestClose={onClose} presentationStyle="pageSheet">
      <View className="flex-1 bg-white">
        <View className="flex-row items-center justify-between px-6 pt-6 pb-3">
          <Text className="text-lg font-bold text-gray-900">Profil du chauffeur</Text>
          <TouchableOpacity onPress={onClose} className="w-10 h-10 items-center justify-center"><X size={22} color="#1F2937" /></TouchableOpacity>
        </View>
        {isLoading || !data ? (
          <View className="flex-1 items-center justify-center"><ActivityIndicator color="#7928CA" /></View>
        ) : (
          <ScrollView className="px-6">
            <View className="flex-row items-center gap-2 mb-1">
              <Text className="text-2xl font-bold text-gray-900">{data.name ?? "Chauffeur"}</Text>
              {data.verified && <BadgeCheck size={22} color="#7928CA" />}
            </View>
            <Text className="text-gray-500 mb-4">
              {data.completed_trips} course(s) effectuée(s)
              {data.member_since ? ` · membre depuis ${new Date(data.member_since).getFullYear()}` : ""}
            </Text>

            <View className="flex-row items-center gap-2 mb-2">
              <Star size={18} color="#F59E0B" fill="#F59E0B" />
              <Text className="text-lg font-bold">{data.rating_count ? data.rating_avg.toFixed(1) : "—"}</Text>
              <Text className="text-gray-400">({data.rating_count} avis)</Text>
            </View>
            {[5, 4, 3, 2, 1].map((s) => (
              <View key={s} className="flex-row items-center gap-2 mb-1">
                <Text className="w-4 text-xs text-gray-500">{s}</Text>
                <View className="flex-1 h-2 bg-gray-100 rounded-full overflow-hidden">
                  <View className="h-2 bg-amber-400" style={{ width: `${((data.rating_breakdown[s] ?? 0) / max) * 100}%` }} />
                </View>
              </View>
            ))}

            {data.vehicle && (
              <View className="mt-5">
                <Text className="text-xs font-semibold text-gray-400 uppercase mb-2">Véhicule</Text>
                <Text className="text-gray-900">{data.vehicle.brand} {data.vehicle.model}{data.vehicle.type ? ` · ${data.vehicle.type}` : ""}</Text>
                <ScrollView horizontal className="mt-2">
                  {data.vehicle.photos.map((uri) => (
                    <Image key={uri} source={{ uri }} style={{ width: 140, height: 100, borderRadius: 12, marginRight: 8 }} />
                  ))}
                </ScrollView>
              </View>
            )}

            {data.recent_reviews.length > 0 && (
              <View className="mt-5 mb-10">
                <Text className="text-xs font-semibold text-gray-400 uppercase mb-2">Avis récents</Text>
                {data.recent_reviews.map((r, i) => (
                  <View key={i} className="mb-3">
                    <Text className="text-amber-500">{"★".repeat(r.score)}</Text>
                    <Text className="text-gray-700">{r.comment}</Text>
                  </View>
                ))}
              </View>
            )}
          </ScrollView>
        )}
      </View>
    </Modal>
  );
}
