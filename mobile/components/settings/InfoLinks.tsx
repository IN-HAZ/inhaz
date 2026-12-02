import { View, Text, TouchableOpacity } from "react-native";
import { useRouter } from "expo-router";
import { ChevronRight, FileText, Globe, HelpCircle, Info, Shield } from "lucide-react-native";

/** Shared "Plus" section for both profile screens (EPIC-09 / EPIC-10). */
export function InfoLinks() {
  const router = useRouter();
  const rows = [
    { label: "Langue", icon: Globe, href: "/settings/language" },
    { label: "Aide & FAQ", icon: HelpCircle, href: "/help" },
    { label: "Politique de confidentialité", icon: Shield, href: "/legal/privacy" },
    { label: "Conditions d'utilisation", icon: FileText, href: "/legal/terms" },
    { label: "À propos d'inHaz", icon: Info, href: "/legal/about" },
  ] as const;

  return (
    <View className="mx-4 mb-4 bg-white rounded-2xl border border-[#EDEDF0] overflow-hidden">
      {rows.map(({ label, icon: Icon, href }, i) => (
        <TouchableOpacity
          key={href}
          onPress={() => router.push(href as any)}
          activeOpacity={0.7}
          className={`flex-row items-center px-4 py-4 ${i > 0 ? "border-t border-[#F2F2F7]" : ""}`}
        >
          <View className="w-8 h-8 rounded-[10px] bg-primary-50 items-center justify-center mr-3">
            <Icon size={16} color="#7928CA" />
          </View>
          <Text className="text-gray-900 text-[15px] flex-1">{label}</Text>
          <ChevronRight size={16} color="#C7C7CC" />
        </TouchableOpacity>
      ))}
    </View>
  );
}
