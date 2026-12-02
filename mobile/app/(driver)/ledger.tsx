import { View, Text, TouchableOpacity, FlatList, ActivityIndicator, RefreshControl } from "react-native";
import { useRouter } from "expo-router";
import { useQuery } from "@tanstack/react-query";
import { ArrowLeft, ArrowDownLeft, ArrowUpRight } from "lucide-react-native";
import { driverApi } from "@/lib/api/driver";
import { getErrorMessage } from "@/lib/api/errors";

/** US-602 — platform commission ledger & driver balance. */
export default function LedgerScreen() {
  const router = useRouter();
  const { data, isLoading, error, refetch, isRefetching } = useQuery({
    queryKey: ["driver", "ledger"],
    queryFn: driverApi.getLedger,
  });

  const pct = data ? Math.min(100, (data.balance_due / Math.max(1, data.max_debt)) * 100) : 0;

  return (
    <View className="flex-1 bg-gray-50">
      <View className="flex-row items-center gap-3 px-6 pt-14 pb-4 bg-white border-b border-gray-100">
        <TouchableOpacity onPress={() => router.back()} className="w-10 h-10 items-center justify-center">
          <ArrowLeft size={22} color="#1F2937" />
        </TouchableOpacity>
        <Text className="text-lg font-bold text-gray-900">Commissions</Text>
      </View>

      {isLoading ? (
        <View className="flex-1 items-center justify-center"><ActivityIndicator color="#7928CA" /></View>
      ) : error || !data ? (
        <Text className="text-center text-gray-500 mt-10">{getErrorMessage(error)}</Text>
      ) : (
        <FlatList
          data={data.entries}
          keyExtractor={(e) => e.id}
          refreshControl={<RefreshControl refreshing={isRefetching} onRefresh={refetch} />}
          contentContainerStyle={{ padding: 20, gap: 8 }}
          ListHeaderComponent={
            <View className="bg-white rounded-2xl p-5 border border-gray-100 mb-4">
              <Text className="text-xs text-gray-500">Commission due à inHaz</Text>
              <Text className={`text-3xl font-black mt-1 ${data.blocked ? "text-red-600" : "text-amber-700"}`}>
                {data.balance_due.toFixed(2)} MAD
              </Text>
              <View className="h-2 bg-gray-100 rounded-full mt-3 overflow-hidden">
                <View className={`h-2 ${data.blocked ? "bg-red-500" : "bg-amber-400"}`} style={{ width: `${pct}%` }} />
              </View>
              <Text className="text-xs text-gray-400 mt-1">Plafond : {data.max_debt} MAD · taux {data.rate_percent}%</Text>
              {data.blocked && (
                <Text className="text-xs text-red-600 mt-3">
                  Plafond atteint : réglez vos frais de plateforme auprès d'inHaz pour recevoir de nouvelles demandes.
                </Text>
              )}
              <Text className="text-xs text-gray-500 mt-4">Gains bruts (espèces encaissées) : {data.gross_earnings.toFixed(2)} MAD</Text>
            </View>
          }
          ListEmptyComponent={<Text className="text-center text-gray-400 mt-6">Aucun mouvement pour le moment.</Text>}
          renderItem={({ item }) => {
            const credit = item.type === "settlement";
            return (
              <View className="bg-white rounded-xl p-4 border border-gray-100 flex-row items-center gap-3">
                <View className={`w-9 h-9 rounded-full items-center justify-center ${credit ? "bg-emerald-50" : "bg-amber-50"}`}>
                  {credit ? <ArrowDownLeft size={18} color="#059669" /> : <ArrowUpRight size={18} color="#D97706" />}
                </View>
                <View className="flex-1">
                  <Text className="text-sm font-semibold text-gray-900">
                    {credit ? `Règlement${item.reference ? ` · ${item.reference}` : ""}` : `Commission trajet #${item.trip_id}`}
                  </Text>
                  <Text className="text-xs text-gray-400">
                    {item.at ? new Date(item.at).toLocaleDateString() : ""}
                    {!credit && item.gross ? ` · ${item.gross} MAD × ${item.rate}%` : ""}
                  </Text>
                </View>
                <Text className={`font-bold ${credit ? "text-emerald-600" : "text-amber-700"}`}>
                  {credit ? "-" : "+"}{Math.abs(item.amount).toFixed(2)}
                </Text>
              </View>
            );
          }}
        />
      )}
    </View>
  );
}
