import { View, Text } from "react-native";
import type { OfferRound } from "@/lib/api/offers";

/**
 * US-403 — negotiation history as chat bubbles. The viewer's own proposals
 * are purple on the right; the other party's are grey on the left.
 */
export function NegotiationThread({ rounds, viewer }: { rounds: OfferRound[]; viewer: "client" | "driver" }) {
  if (!rounds.length) return null;

  return (
    <View className="gap-2 my-2">
      {rounds.map((r) => {
        const mine = r.proposed_by === viewer;
        return (
          <View key={r.id} className={`max-w-[80%] rounded-2xl px-3 py-2 ${mine ? "self-end bg-primary-800" : "self-start bg-gray-100"}`}>
            <Text className={`font-bold ${mine ? "text-white" : "text-gray-900"}`}>{Number(r.price).toFixed(0)} MAD</Text>
            {!!r.message && <Text className={`text-xs ${mine ? "text-white/80" : "text-gray-500"}`}>{r.message}</Text>}
            <Text className={`text-[10px] mt-0.5 ${mine ? "text-white/60" : "text-gray-400"}`}>
              {r.proposed_by === "client" ? "Client" : "Chauffeur"} ·{" "}
              {new Date(r.created_at).toLocaleTimeString([], { hour: "2-digit", minute: "2-digit" })}
            </Text>
          </View>
        );
      })}
    </View>
  );
}
