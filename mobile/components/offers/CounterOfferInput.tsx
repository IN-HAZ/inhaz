import { useState } from "react";
import { View, Text, TextInput, TouchableOpacity, ActivityIndicator } from "react-native";

const MIN_PRICE = 20;

/** US-403 §4.2 — price input with immediate < 20 MAD validation. */
export function CounterOfferInput({
  onSubmit,
  isSubmitting,
  label = "Contre-proposer",
}: {
  onSubmit: (price: number) => void;
  isSubmitting?: boolean;
  label?: string;
}) {
  const [value, setValue] = useState("");
  const price = Number(value);
  const tooLow = value !== "" && (!Number.isFinite(price) || price < MIN_PRICE);

  return (
    <View className="mt-2">
      <View className="flex-row gap-2">
        <TextInput
          value={value}
          onChangeText={(t) => setValue(t.replace(/[^0-9.]/g, ""))}
          keyboardType="numeric"
          placeholder="Prix (MAD)"
          placeholderTextColor="#9CA3AF"
          className={`flex-1 bg-gray-50 border rounded-xl px-3 py-2.5 text-sm text-gray-900 ${tooLow ? "border-red-400" : "border-gray-200"}`}
        />
        <TouchableOpacity
          disabled={!value || tooLow || isSubmitting}
          onPress={() => {
            onSubmit(price);
            setValue("");
          }}
          className={`px-4 rounded-xl items-center justify-center bg-primary-800 ${!value || tooLow || isSubmitting ? "opacity-50" : ""}`}
        >
          {isSubmitting ? <ActivityIndicator color="white" size="small" /> : <Text className="text-white font-semibold text-sm">{label}</Text>}
        </TouchableOpacity>
      </View>
      {tooLow && <Text className="text-red-500 text-xs mt-1">Le montant minimum est de {MIN_PRICE} MAD</Text>}
    </View>
  );
}
