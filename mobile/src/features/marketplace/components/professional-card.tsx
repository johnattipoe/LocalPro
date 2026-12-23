import { Pressable, StyleSheet, View } from 'react-native';
import { LocalizedText as Text } from '@/localized-text';

import type { Professional } from '@/features/marketplace/data';
import { colors, radius, shadow, spacing } from '@/theme/tokens';

export function ProfessionalCard({ professional }: { professional: Professional }) {
  return (
    <View style={styles.card}>
      <View style={styles.avatar}><Text style={styles.initials}>{professional.initials}</Text></View>
      <View style={styles.details}>
        <View style={styles.nameRow}><Text numberOfLines={1} style={styles.name}>{professional.name}</Text>{professional.verified && <Text style={styles.check}>✓</Text>}</View>
        <Text style={styles.trade}>{professional.trade} · {professional.service}</Text>
        <View style={styles.meta}><Text style={styles.rating}>★ {professional.rating}</Text><Text style={styles.reviews}>({professional.reviews} reviews)</Text><Text style={styles.verified}>Verified</Text></View>
        <Text style={styles.price}>From {professional.price}</Text>
      </View>
      <Pressable accessibilityRole="button" style={styles.book}><Text style={styles.bookText}>View</Text></Pressable>
    </View>
  );
}

const styles = StyleSheet.create({
  card: { flexDirection: 'row', alignItems: 'center', gap: 11, padding: 12, borderRadius: radius.md, borderWidth: 1, borderColor: colors.line, backgroundColor: colors.white, ...shadow.card },
  avatar: { width: 57, height: 57, borderRadius: 17, alignItems: 'center', justifyContent: 'center', backgroundColor: '#e8f0ff' },
  initials: { color: colors.blue, fontSize: 17, fontWeight: '900' },
  details: { flex: 1, minWidth: 0 },
  nameRow: { flexDirection: 'row', alignItems: 'center', gap: 5 },
  name: { flexShrink: 1, color: colors.ink, fontSize: 13, fontWeight: '900' },
  check: { color: colors.white, backgroundColor: colors.green, overflow: 'hidden', width: 15, height: 15, borderRadius: 8, textAlign: 'center', fontSize: 10, fontWeight: '900' },
  trade: { color: colors.muted, fontSize: 10, marginTop: 3 },
  meta: { flexDirection: 'row', alignItems: 'center', gap: 5, marginTop: 5 },
  rating: { color: colors.gold, fontSize: 10, fontWeight: '900' },
  reviews: { color: colors.muted, fontSize: 9 },
  verified: { color: colors.green, fontSize: 9, fontWeight: '700' },
  price: { color: colors.ink, fontSize: 10, fontWeight: '800', marginTop: 5 },
  book: { alignSelf: 'flex-end', paddingHorizontal: spacing.sm, paddingVertical: 8, borderRadius: 10, backgroundColor: colors.blue },
  bookText: { color: colors.white, fontSize: 10, fontWeight: '800' },
});
