import { View, Text } from "react-native";

/**
 * Minimal markdown for CMS pages: #/##/### headings, "- " bullets,
 * **bold** inline, paragraphs. Enough for legal copy without a dependency.
 */
export function Markdown({ source, rtl = false }: { source: string; rtl?: boolean }) {
  const align = { textAlign: rtl ? ("right" as const) : ("left" as const), writingDirection: rtl ? ("rtl" as const) : ("ltr" as const) };

  const inline = (line: string) =>
    line.split(/(\*\*[^*]+\*\*)/g).map((part, i) =>
      part.startsWith("**") && part.endsWith("**") ? (
        <Text key={i} className="font-bold">{part.slice(2, -2)}</Text>
      ) : (
        part
      )
    );

  return (
    <View>
      {source.split(/\n/).map((raw, i) => {
        const line = raw.trimEnd();
        if (!line.trim()) return <View key={i} className="h-2" />;
        const h = /^(#{1,3})\s+(.*)$/.exec(line);
        if (h) {
          const size = h[1].length === 1 ? "text-2xl" : h[1].length === 2 ? "text-lg" : "text-base";
          return <Text key={i} style={align} className={`${size} font-bold text-gray-900 mt-3 mb-1`}>{h[2]}</Text>;
        }
        if (/^[-*]\s+/.test(line)) {
          return (
            <View key={i} className={`flex-row gap-2 mb-1 ${rtl ? "flex-row-reverse" : ""}`}>
              <Text className="text-gray-500">•</Text>
              <Text style={align} className="flex-1 text-gray-700 leading-6">{inline(line.replace(/^[-*]\s+/, ""))}</Text>
            </View>
          );
        }
        return <Text key={i} style={align} className="text-gray-700 leading-6 mb-1">{inline(line)}</Text>;
      })}
    </View>
  );
}
