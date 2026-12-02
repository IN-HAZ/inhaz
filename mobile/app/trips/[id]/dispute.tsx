import { useState } from "react";
import { View, Text, TextInput, TouchableOpacity, ScrollView, Image, ActivityIndicator, Alert } from "react-native";
import { useLocalSearchParams, useRouter } from "expo-router";
import { ArrowLeft, ImagePlus, X } from "lucide-react-native";
import { disputesApi, type DisputeCategory } from "@/lib/api/chat";
import { getErrorMessage } from "@/lib/api/errors";
import { useImagePicker, type PickedImage } from "@/lib/hooks/useImagePicker";

const CATEGORIES: { value: DisputeCategory; label: string }[] = [
  { value: "damage", label: "Colis endommagé" },
  { value: "delay", label: "Retard important" },
  { value: "unprofessional", label: "Comportement" },
  { value: "payment_issue", label: "Problème de paiement" },
  { value: "other", label: "Autre" },
];

/** US-603 — report a problem on a trip (category, description, up to 5 photos). */
export default function DisputeScreen() {
  const { id } = useLocalSearchParams<{ id: string }>();
  const router = useRouter();
  const [category, setCategory] = useState<DisputeCategory | null>(null);
  const [description, setDescription] = useState("");
  const [photos, setPhotos] = useState<PickedImage[]>([]);
  const [submitting, setSubmitting] = useState(false);
  const { pickFromLibrary } = useImagePicker({ multiple: true, quality: 0.6 });

  const canSubmit = !!category && description.trim().length >= 10 && !submitting;

  const addPhotos = async () => {
    const res = await pickFromLibrary();
    if (res?.images.length) setPhotos((p) => [...p, ...res.images].slice(0, 5));
  };

  const submit = async () => {
    if (!canSubmit || !category) return;
    setSubmitting(true);
    try {
      const res = await disputesApi.file(
        Number(id),
        category,
        description.trim(),
        photos.map((p, i) => ({ uri: p.uri, name: p.fileName ?? `photo-${i}.jpg` }))
      );
      Alert.alert("Signalement envoyé", res.message, [{ text: "OK", onPress: () => router.back() }]);
    } catch (e) {
      Alert.alert("Erreur", getErrorMessage(e));
    } finally {
      setSubmitting(false);
    }
  };

  return (
    <View className="flex-1 bg-gray-50">
      <View className="flex-row items-center gap-3 px-6 pt-14 pb-4 bg-white border-b border-gray-100">
        <TouchableOpacity onPress={() => router.back()} className="w-10 h-10 items-center justify-center">
          <ArrowLeft size={22} color="#1F2937" />
        </TouchableOpacity>
        <Text className="text-lg font-bold text-gray-900">Signaler un problème</Text>
      </View>
      <ScrollView className="flex-1 px-6 pt-4">
        <Text className="text-xs font-semibold text-gray-400 uppercase mb-2">Catégorie *</Text>
        <View className="flex-row flex-wrap gap-2 mb-5">
          {CATEGORIES.map((c) => (
            <TouchableOpacity
              key={c.value}
              onPress={() => setCategory(c.value)}
              className={`px-3 py-2 rounded-full border ${category === c.value ? "bg-primary-800 border-primary-800" : "bg-white border-gray-200"}`}
            >
              <Text className={category === c.value ? "text-white text-sm" : "text-gray-700 text-sm"}>{c.label}</Text>
            </TouchableOpacity>
          ))}
        </View>

        <Text className="text-xs font-semibold text-gray-400 uppercase mb-2">Description * (10 caractères min.)</Text>
        <TextInput
          value={description}
          onChangeText={setDescription}
          multiline
          maxLength={2000}
          placeholder="Décrivez ce qui s'est passé…"
          placeholderTextColor="#9CA3AF"
          className="bg-white border border-gray-200 rounded-xl px-4 py-3 text-sm text-gray-900 mb-5"
          style={{ minHeight: 120, textAlignVertical: "top" }}
        />

        <Text className="text-xs font-semibold text-gray-400 uppercase mb-2">Photos ({photos.length}/5)</Text>
        <View className="flex-row flex-wrap gap-2 mb-8">
          {photos.map((p, i) => (
            <View key={p.uri}>
              <Image source={{ uri: p.uri }} style={{ width: 80, height: 80, borderRadius: 12 }} />
              <TouchableOpacity onPress={() => setPhotos((all) => all.filter((_, j) => j !== i))} className="absolute -top-2 -right-2 bg-white rounded-full p-1 border border-gray-200">
                <X size={12} color="#DC2626" />
              </TouchableOpacity>
            </View>
          ))}
          {photos.length < 5 && (
            <TouchableOpacity onPress={addPhotos} className="w-20 h-20 rounded-xl border border-dashed border-gray-300 items-center justify-center bg-white">
              <ImagePlus size={22} color="#6B7280" />
            </TouchableOpacity>
          )}
        </View>

        <TouchableOpacity onPress={submit} disabled={!canSubmit} className={`bg-primary-800 py-4 rounded-xl items-center mb-12 ${canSubmit ? "" : "opacity-50"}`}>
          {submitting ? <ActivityIndicator color="white" /> : <Text className="text-white font-bold">Envoyer le signalement</Text>}
        </TouchableOpacity>
      </ScrollView>
    </View>
  );
}
