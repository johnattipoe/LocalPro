import { Pressable, StyleSheet, View } from 'react-native';
import { LocalizedText as Text } from '@/localized-text';

import type { Category } from '@/features/marketplace/data';
import { colors, radius } from '@/theme/tokens';

type Props = Category & { selected: boolean; onPress: () => void };

export function CategoryTile({ name, symbol, tint, count, selected, onPress }: Props) {
  return (
    <Pressable accessibilityRole="button" accessibilityState={{ selected }} onPress={onPress} style={[styles.card, selected && styles.selected]}>
      <View style={[styles.icon, { backgroundColor: selected ? '#dbe8ff' : tint }]}><Text style={styles.symbol}>{symbol}</Text></View>
      <Text numberOfLines={1} style={styles.name}>{name}</Text>
      <Text style={styles.count}>{count} local pros</Text>
    </Pressable>
  );
}

const styles = StyleSheet.create({
  card: { width: 112, minHeight: 112, padding: 11, justifyContent: 'center', borderRadius: radius.md, borderWidth: 1, borderColor: colors.line, backgroundColor: colors.white },
  selected: { borderColor: colors.blue, backgroundColor: colors.blueSoft },
  icon: { width: 39, height: 39, borderRadius: 13, alignItems: 'center', justifyContent: 'center', marginBottom: 8 },
  symbol: { color: colors.blue, fontSize: 23, fontWeight: '900' },
  name: { color: colors.ink, fontSize: 11, fontWeight: '800' },
  count: { color: colors.muted, fontSize: 9, marginTop: 3 },
});
