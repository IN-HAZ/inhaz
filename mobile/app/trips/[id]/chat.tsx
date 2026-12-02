import { useEffect, useRef, useState } from "react";
import {
  View, Text, TextInput, TouchableOpacity, FlatList, KeyboardAvoidingView, Platform, Image, ActivityIndicator,
} from "react-native";
import { useLocalSearchParams, useRouter } from "expo-router";
import { ArrowLeft, Camera, Send } from "lucide-react-native";
import { useQuery, useQueryClient } from "@tanstack/react-query";
import * as Haptics from "expo-haptics";
import { chatApi, type ChatMessage } from "@/lib/api/chat";
import { getAuthToken } from "@/lib/api/client";
import { getErrorMessage } from "@/lib/api/errors";
import { useAuthStore } from "@/lib/store/auth";
import { useRealtimeChannel } from "@/lib/hooks/useRealtimeChannel";
import { useImagePicker } from "@/lib/hooks/useImagePicker";
import { useToast } from "@/components/ui";

/** US-503 — in-app trip chat (text + photo), live over `private-trip.{id}`. */
export default function TripChatScreen() {
  const { id } = useLocalSearchParams<{ id: string }>();
  const tripId = Number(id);
  const router = useRouter();
  const toast = useToast();
  const me = useAuthStore((s) => s.user?.id);
  const queryClient = useQueryClient();
  const key = ["trips", "messages", tripId] as const;
  const [text, setText] = useState("");
  const [sending, setSending] = useState(false);
  const listRef = useRef<FlatList<ChatMessage>>(null);
  const { pickFromLibrary } = useImagePicker({ quality: 0.6 });

  const { data: messages = [], isLoading } = useQuery({
    queryKey: key,
    queryFn: () => chatApi.list(tripId),
    enabled: !!tripId,
  });

  const append = (m: ChatMessage) =>
    queryClient.setQueryData<ChatMessage[]>(key, (prev = []) => (prev.some((x) => x.id === m.id) ? prev : [...prev, m]));

  useRealtimeChannel(tripId ? `trip.${tripId}` : null, {
    "message.sent": ({ message }: { message: ChatMessage }) => {
      append(message);
      if (message.sender_id !== me) Haptics.impactAsync(Haptics.ImpactFeedbackStyle.Light).catch(() => {});
    },
  });

  useEffect(() => {
    if (messages.length) setTimeout(() => listRef.current?.scrollToEnd({ animated: true }), 50);
  }, [messages.length]);

  const send = async () => {
    const content = text.trim();
    if (!content || sending) return;
    setSending(true);
    try {
      append(await chatApi.sendText(tripId, content));
      setText("");
    } catch (e) {
      toast.error(getErrorMessage(e));
    } finally {
      setSending(false);
    }
  };

  const sendPhoto = async () => {
    const res = await pickFromLibrary();
    const img = res?.images[0];
    if (!img) return;
    setSending(true);
    try {
      append(await chatApi.sendPhoto(tripId, img.uri, img.fileName ?? "photo.jpg"));
    } catch (e) {
      toast.error(getErrorMessage(e));
    } finally {
      setSending(false);
    }
  };

  const token = getAuthToken();

  return (
    <KeyboardAvoidingView className="flex-1 bg-gray-50" behavior={Platform.OS === "ios" ? "padding" : undefined}>
      <View className="flex-row items-center gap-3 px-6 pt-14 pb-4 bg-white border-b border-gray-100">
        <TouchableOpacity onPress={() => router.back()} className="w-10 h-10 items-center justify-center">
          <ArrowLeft size={22} color="#1F2937" />
        </TouchableOpacity>
        <Text className="text-lg font-bold text-gray-900 flex-1">Discussion · Trajet #{tripId}</Text>
      </View>

      {isLoading ? (
        <View className="flex-1 items-center justify-center"><ActivityIndicator color="#7928CA" /></View>
      ) : (
        <FlatList
          ref={listRef}
          data={messages}
          keyExtractor={(m) => String(m.id)}
          contentContainerStyle={{ padding: 16, gap: 8 }}
          ListEmptyComponent={<Text className="text-center text-gray-400 mt-10">Aucun message pour le moment.</Text>}
          renderItem={({ item }) => {
            const mine = item.sender_id === me;
            return (
              <View className={`max-w-[80%] rounded-2xl px-3 py-2 ${mine ? "self-end bg-primary-800" : "self-start bg-white border border-gray-100"}`}>
                {item.photo_url ? (
                  <Image
                    source={{ uri: item.photo_url, headers: token ? { Authorization: `Bearer ${token}` } : undefined }}
                    style={{ width: 200, height: 200, borderRadius: 12 }}
                  />
                ) : (
                  <Text className={mine ? "text-white" : "text-gray-900"}>{item.content}</Text>
                )}
                <Text className={`text-[10px] mt-1 ${mine ? "text-white/70" : "text-gray-400"}`}>
                  {new Date(item.created_at).toLocaleTimeString([], { hour: "2-digit", minute: "2-digit" })}
                  {mine && item.read_at ? " · Lu" : ""}
                </Text>
              </View>
            );
          }}
        />
      )}

      <View className="flex-row items-center gap-2 px-4 py-3 bg-white border-t border-gray-100">
        <TouchableOpacity onPress={sendPhoto} disabled={sending} className="w-11 h-11 items-center justify-center rounded-full bg-gray-100">
          <Camera size={20} color="#4B5563" />
        </TouchableOpacity>
        <TextInput
          value={text}
          onChangeText={setText}
          placeholder="Votre message…"
          placeholderTextColor="#9CA3AF"
          maxLength={1000}
          className="flex-1 bg-gray-50 border border-gray-200 rounded-full px-4 py-2.5 text-sm text-gray-900"
          onSubmitEditing={send}
          returnKeyType="send"
        />
        <TouchableOpacity onPress={send} disabled={sending || !text.trim()} className={`w-11 h-11 items-center justify-center rounded-full bg-primary-800 ${sending || !text.trim() ? "opacity-50" : ""}`}>
          {sending ? <ActivityIndicator color="white" size="small" /> : <Send size={18} color="white" />}
        </TouchableOpacity>
      </View>
    </KeyboardAvoidingView>
  );
}
