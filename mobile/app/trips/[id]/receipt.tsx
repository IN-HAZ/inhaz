import { View, Text, TouchableOpacity, ScrollView, ActivityIndicator, Linking } from "react-native";
import { useLocalSearchParams, useRouter } from "expo-router";
import { useQuery } from "@tanstack/react-query";
import { ArrowLeft, CheckCircle2, Download } from "lucide-react-native";
import { tripsApi } from "@/lib/api/trips";
import { getErrorMessage } from "@/lib/api/errors";

/** US-601 — digital COD receipt with itemized breakdown + download. */
export default function ReceiptScreen() {
  const { id } = useLocalSearchParams<{ id: string }>();
  const router = useRouter();
  const { data: r, isLoading, error } = useQuery({
    queryKey: ["trips", "receipt", Number(id)],
    queryFn: () => tripsApi.receipt(Number(id)),
    enabled: !!id,
  });

  const fmt = (iso: string | null) => (iso ? new Date(iso).toLocaleString([], { dateStyle: "short", timeStyle: "short" }) : "—");
  const rows: [string, string][] = r
    ? [
        ["Client", r.client_name ?? "—"],
        ["Chauffeur", r.driver_name ?? "—"],
        ["Véhicule", r.vehicle_type ?? "—"],
        ["Départ", r.origin ?? "—"],
        ["Arrivée", r.destination ?? "—"],
        ["Prise en charge", fmt(r.picked_up_at)],
        ["Livré le", fmt(r.delivered_at)],
        ["Prix convenu", `${r.total.toFixed(2)} MAD`],
        ["Paiement", "Espèces à la livraison"],
      ]
    : [];

  return (
    <View className="flex-1 bg-gray-50">
      <View className="flex-row items-center gap-3 px-6 pt-14 pb-4 bg-white border-b border-gray-100">
        <TouchableOpacity onPress={() => router.back()} className="w-10 h-10 items-center justify-center">
          <ArrowLeft size={22} color="#1F2937" />
        </TouchableOpacity>
        <Text className="text-lg font-bold text-gray-900">Reçu</Text>
      </View>
      {isLoading ? (
        <View className="flex-1 items-center justify-center"><ActivityIndicator color="#7928CA" /></View>
      ) : error || !r ? (
        <Text className="text-center text-gray-500 mt-10 px-6">{getErrorMessage(error)}</Text>
      ) : (
        <ScrollView contentContainerStyle={{ padding: 20, paddingBottom: 48 }}>
          <View className="items-center mb-5">
            <CheckCircle2 size={48} color="#16A34A" />
            <Text className="text-lg font-bold text-gray-900 mt-2">Trajet payé et terminé</Text>
            <Text className="text-3xl font-black text-primary-800 mt-1">{r.total.toFixed(0)} MAD</Text>
            <Text className="text-xs text-gray-400">Espèces · {r.number}</Text>
          </View>
          <View className="bg-white rounded-2xl border border-gray-100 px-4">
            {rows.map(([k, v], i) => (
              <View key={k} className={`flex-row py-3 ${i > 0 ? "border-t border-gray-100" : ""}`}>
                <Text className="text-gray-500 text-sm w-32">{k}</Text>
                <Text className="text-gray-900 text-sm font-medium flex-1 text-right">{v}</Text>
              </View>
            ))}
          </View>
          <Text className="text-xs text-gray-400 mt-3">
            La commission de plateforme ({r.commission_note.rate_percent}%) est à la charge du chauffeur.
          </Text>
          <TouchableOpacity
            onPress={() => Linking.openURL(r.download_url)}
            className="flex-row items-center justify-center gap-2 bg-primary-800 py-4 rounded-xl mt-6"
          >
            <Download size={18} color="white" />
            <Text className="text-white font-bold">Télécharger le reçu</Text>
          </TouchableOpacity>
        </ScrollView>
      )}
    </View>
  );
}
