import { useState } from "react";
import { View, Text, TextInput, TouchableOpacity, FlatList, ActivityIndicator, Alert } from "react-native";
import { useRouter } from "expo-router";
import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import * as Location from "expo-location";
import { ArrowLeft, MapPin, Trash2, LocateFixed } from "lucide-react-native";
import { addressesApi } from "@/lib/api/addresses";
import { reverseGeocode } from "@/lib/api/geocoding";
import { getErrorMessage } from "@/lib/api/errors";

/** US-304 — address book: list, add from current position, delete. */
export default function AddressesScreen() {
  const router = useRouter();
  const qc = useQueryClient();
  const { data = [], isLoading } = useQuery({ queryKey: ["addresses"], queryFn: addressesApi.list });
  const [label, setLabel] = useState("");
  const [point, setPoint] = useState<{ address: string; latitude: number; longitude: number } | null>(null);
  const [locating, setLocating] = useState(false);

  const create = useMutation({
    mutationFn: () => addressesApi.create({ label: label.trim(), ...point! }),
    onSuccess: () => {
      setLabel("");
      setPoint(null);
      qc.invalidateQueries({ queryKey: ["addresses"] });
    },
    onError: (e) => Alert.alert("Erreur", getErrorMessage(e)),
  });
  const remove = useMutation({
    mutationFn: addressesApi.remove,
    onSuccess: () => qc.invalidateQueries({ queryKey: ["addresses"] }),
  });

  const locate = async () => {
    setLocating(true);
    try {
      const { status } = await Location.requestForegroundPermissionsAsync();
      if (status !== "granted") return Alert.alert("Permission refusée", "Accès à la géolocalisation requis.");
      const pos = await Location.getCurrentPositionAsync({ accuracy: Location.Accuracy.High });
      const address = await reverseGeocode(pos.coords.latitude, pos.coords.longitude);
      setPoint({ address, latitude: pos.coords.latitude, longitude: pos.coords.longitude });
    } finally {
      setLocating(false);
    }
  };

  return (
    <View className="flex-1 bg-gray-50">
      <View className="flex-row items-center gap-3 px-6 pt-14 pb-4 bg-white border-b border-gray-100">
        <TouchableOpacity onPress={() => router.back()} className="w-10 h-10 items-center justify-center">
          <ArrowLeft size={22} color="#1F2937" />
        </TouchableOpacity>
        <Text className="text-lg font-bold text-gray-900">Mes adresses</Text>
      </View>

      <View className="bg-white m-4 p-4 rounded-2xl border border-gray-100">
        <Text className="text-xs font-semibold text-gray-400 uppercase mb-2">Nouvelle adresse</Text>
        <TextInput value={label} onChangeText={setLabel} placeholder="Nom (Maison, Bureau…)" maxLength={50} placeholderTextColor="#9CA3AF"
          className="bg-gray-50 border border-gray-200 rounded-xl px-4 py-3 text-sm mb-2" />
        <TouchableOpacity onPress={locate} disabled={locating} className="flex-row items-center gap-2 bg-gray-50 border border-gray-200 rounded-xl px-4 py-3 mb-3">
          {locating ? <ActivityIndicator size="small" color="#7928CA" /> : <LocateFixed size={16} color="#7928CA" />}
          <Text className="text-sm text-gray-700 flex-1" numberOfLines={2}>{point?.address ?? "Utiliser ma position actuelle"}</Text>
        </TouchableOpacity>
        <TouchableOpacity onPress={() => create.mutate()} disabled={!label.trim() || !point || create.isPending}
          className={`bg-primary-800 py-3 rounded-xl items-center ${!label.trim() || !point ? "opacity-50" : ""}`}>
          <Text className="text-white font-semibold">Enregistrer</Text>
        </TouchableOpacity>
      </View>

      {isLoading ? (
        <ActivityIndicator color="#7928CA" />
      ) : (
        <FlatList
          data={data}
          keyExtractor={(a) => a.id}
          contentContainerStyle={{ paddingHorizontal: 16, gap: 8, paddingBottom: 40 }}
          ListEmptyComponent={<Text className="text-center text-gray-400 mt-4">Aucune adresse enregistrée.</Text>}
          renderItem={({ item }) => (
            <View className="bg-white rounded-xl p-4 border border-gray-100 flex-row items-center gap-3">
              <MapPin size={18} color="#7928CA" />
              <View className="flex-1">
                <Text className="font-semibold text-gray-900">{item.label}</Text>
                <Text className="text-xs text-gray-500" numberOfLines={2}>{item.address}</Text>
              </View>
              <TouchableOpacity onPress={() => remove.mutate(item.id)} className="p-2">
                <Trash2 size={18} color="#DC2626" />
              </TouchableOpacity>
            </View>
          )}
        />
      )}
    </View>
  );
}
