import { PropsWithChildren } from 'react';
import { Image, Linking, Pressable, StyleSheet, View } from 'react-native';
import { LocalizedText as Text } from '@/localized-text';
import { useLanguage } from '@/language-context';

import { colors, shadow, spacing } from '@/theme/tokens';

export function SectionHeading({ title, action, onAction }: { title: string; action?: string; onAction?: () => void }) {
  return <View style={styles.section}><Text style={styles.sectionTitle}>{title}</Text>{action && onAction ? <Pressable onPress={onAction} hitSlop={8}><Text style={styles.sectionAction}>{action}</Text></Pressable> : null}</View>;
}

export function CustomerHero({ eyebrow, title, body, action, onAction }: { eyebrow: string; title: string; body: string; action?: string; onAction?: () => void }) {
  return <View style={styles.hero}>
    <View style={styles.heroOrb} /><Text style={styles.eyebrow}>{eyebrow}</Text><Text style={styles.heroTitle}>{title}</Text><Text style={styles.heroBody}>{body}</Text>
    {action && onAction ? <Pressable onPress={onAction} style={({ pressed }) => [styles.heroButton, pressed && styles.pressed]}><Text style={styles.heroButtonText}>{action}  ›</Text></Pressable> : null}
  </View>;
}

export function StatCard({ value, label, icon, tone = 'blue' }: { value: string | number; label: string; icon: string; tone?: 'blue' | 'green' | 'orange' }) {
  return <View style={styles.stat}><View style={[styles.statIcon, tone === 'green' ? styles.greenTone : tone === 'orange' ? styles.orangeTone : styles.blueTone]}><Text style={styles.statGlyph}>{icon}</Text></View><Text style={styles.statValue}>{value}</Text><Text style={styles.statLabel}>{label}</Text></View>;
}

export function ProviderCard({ provider, saved, onSave, onViewProfile, onRequest }: {
  provider: { id: number; name: string; profession: string; city: string; rating: number; review_count: number; starting_price: number | null; accepting_requests: boolean; services?: { title: string }[]; photo_url?: string | null; location_latitude?: number | null; location_longitude?: number | null };
  saved?: boolean; onSave?: () => void; onViewProfile?: () => void; onRequest: () => void;
}) {
  const { t } = useLanguage();
  const directions = () => {
    const destination = provider.location_latitude != null && provider.location_longitude != null
      ? `${provider.location_latitude},${provider.location_longitude}`
      : `${encodeURIComponent(`${provider.name}, ${provider.city}, Volta Region, Ghana`)}`;
    void Linking.openURL(`https://www.google.com/maps/dir/?api=1&destination=${destination}`);
  };
  return <View style={styles.proCard}>
    <View style={styles.proTop}>
      <View style={styles.proAvatar}>{provider.photo_url ? <Image source={{ uri: provider.photo_url }} style={styles.proAvatarImage} /> : <Text style={styles.proInitial}>{provider.name.trim().charAt(0).toUpperCase()}</Text>}</View>
      <View style={styles.proCopy}><Text style={styles.proName} numberOfLines={1}>{provider.name}</Text><Text style={styles.proTrade}>{provider.profession}  ·  {provider.city}</Text><Text style={styles.proRating}>★ {Number(provider.rating || 0).toFixed(1)}  <Text style={styles.proReviews}>({provider.review_count} reviews)</Text></Text></View>
      {onSave ? <Pressable onPress={onSave} style={styles.saveButton} accessibilityRole="button" accessibilityLabel={t(saved ? 'Remove saved professional' : 'Save professional')}><Text style={[styles.saveIcon, saved && styles.savedIcon]}>{saved ? '♥' : '♡'}</Text></Pressable> : null}
    </View>
    <View style={styles.proMeta}><View style={[styles.availability, !provider.accepting_requests && styles.unavailable]}><View style={[styles.dot, !provider.accepting_requests && styles.grayDot]} /><Text style={[styles.availabilityText, !provider.accepting_requests && styles.unavailableText]}>{provider.accepting_requests ? 'Accepting requests' : 'Unavailable'}</Text></View><Text style={styles.proPrice}>{provider.starting_price == null ? 'Ask for a quote' : `From GH₵ ${Number(provider.starting_price).toFixed(0)}`}</Text></View>
    {provider.services?.length ? <Text style={styles.serviceHint} numberOfLines={1}>{provider.services.slice(0, 2).map((service) => service.title).join('  ·  ')}</Text> : null}
    <View style={styles.proActions}><Pressable onPress={directions} style={styles.outlineButton}><Text style={styles.outlineText}>Directions</Text></Pressable>{onViewProfile ? <Pressable onPress={onViewProfile} style={styles.profileButton}><Text style={styles.profileButtonText}>Profile</Text></Pressable> : null}<Pressable disabled={!provider.accepting_requests} onPress={onRequest} style={[styles.requestButton, !provider.accepting_requests && styles.disabledButton]}><Text style={styles.requestText}>{provider.accepting_requests ? 'Request' : 'Unavailable'}</Text></Pressable></View>
  </View>;
}

export function FilterPill({ label, selected, onPress }: { label: string; selected: boolean; onPress: () => void }) {
  return <Pressable onPress={onPress} style={[styles.pill, selected && styles.pillSelected]}><Text style={[styles.pillText, selected && styles.pillTextSelected]}>{label}</Text></Pressable>;
}

export function InfoPanel({ title, children, tone = 'blue' }: PropsWithChildren<{ title: string; tone?: 'blue' | 'green' | 'orange' }>) {
  return <View style={[styles.panel, tone === 'green' ? styles.panelGreen : tone === 'orange' ? styles.panelOrange : null]}><Text style={styles.panelTitle}>{title}</Text>{children}</View>;
}

export function money(value: number | null | undefined) {
  return value == null ? 'Awaiting quote' : `GH₵ ${Number(value).toFixed(2)}`;
}

const styles = StyleSheet.create({
  section: { marginTop: spacing.sm, flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between' },
  sectionTitle: { color: colors.ink, fontSize: 17, fontWeight: '900', letterSpacing: -.3 },
  sectionAction: { color: colors.blue, fontSize: 11, fontWeight: '900' },
  hero: { overflow: 'hidden', position: 'relative', padding: 21, minHeight: 205, justifyContent: 'center', borderRadius: 24, backgroundColor: '#0842b7', ...shadow.card },
  heroOrb: { position: 'absolute', width: 190, height: 190, borderRadius: 100, right: -48, top: -58, backgroundColor: '#1f70f4', opacity: .66 },
  eyebrow: { color: '#c8dcff', fontSize: 9, letterSpacing: 1.5, fontWeight: '900' },
  heroTitle: { maxWidth: 280, marginTop: 9, color: colors.white, fontSize: 25, lineHeight: 30, fontWeight: '900', letterSpacing: -.6 },
  heroBody: { maxWidth: 260, color: '#e4edff', fontSize: 12, lineHeight: 18, marginTop: 7 },
  heroButton: { alignSelf: 'flex-start', marginTop: 14, paddingVertical: 10, paddingHorizontal: 15, borderRadius: 11, backgroundColor: colors.white },
  heroButtonText: { color: colors.blueDark, fontSize: 11, fontWeight: '900' }, pressed: { opacity: .78, transform: [{ scale: .98 }] },
  stat: { flex: 1, minWidth: 90, minHeight: 111, alignItems: 'flex-start', justifyContent: 'center', padding: 12, borderRadius: 18, borderWidth: 1, borderColor: colors.line, backgroundColor: colors.white, ...shadow.card },
  statIcon: { width: 29, height: 29, borderRadius: 10, justifyContent: 'center', alignItems: 'center' }, blueTone: { backgroundColor: '#e9f1ff' }, greenTone: { backgroundColor: '#e4f7ef' }, orangeTone: { backgroundColor: '#fff1dc' },
  statGlyph: { color: colors.blue, fontSize: 13, fontWeight: '900' }, statValue: { color: colors.ink, fontSize: 20, fontWeight: '900', marginTop: 8 }, statLabel: { color: colors.muted, fontSize: 9, fontWeight: '700', marginTop: 2 },
  proCard: { padding: 14, borderWidth: 1, borderColor: colors.line, borderRadius: 19, backgroundColor: colors.white, gap: 10, ...shadow.card },
  proTop: { flexDirection: 'row', alignItems: 'center', gap: 11 }, proAvatar: { width: 48, height: 48, overflow: 'hidden', borderRadius: 16, alignItems: 'center', justifyContent: 'center', backgroundColor: '#e9f1ff' }, proAvatarImage: { width: '100%', height: '100%' }, proInitial: { color: colors.blue, fontSize: 17, fontWeight: '900' },
  proCopy: { flex: 1, minWidth: 0 }, proName: { color: colors.ink, fontSize: 14, fontWeight: '900' }, proTrade: { color: colors.muted, fontSize: 10, marginTop: 3 }, proRating: { color: '#d98c00', fontSize: 10, fontWeight: '900', marginTop: 4 }, proReviews: { color: colors.muted, fontWeight: '600' },
  saveButton: { width: 35, height: 35, alignItems: 'center', justifyContent: 'center', borderRadius: 12, backgroundColor: '#f6f8fc' }, saveIcon: { color: colors.muted, fontSize: 20 }, savedIcon: { color: '#e64e67' },
  proMeta: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', gap: 8 }, availability: { flexDirection: 'row', alignItems: 'center', gap: 6, paddingHorizontal: 9, paddingVertical: 6, borderRadius: 20, backgroundColor: '#e9f8ef' }, dot: { width: 6, height: 6, borderRadius: 4, backgroundColor: colors.green }, availabilityText: { color: '#157449', fontSize: 9, fontWeight: '800' }, unavailable: { backgroundColor: '#f1f3f6' }, grayDot: { backgroundColor: '#8a95a6' }, unavailableText: { color: colors.muted }, proPrice: { color: colors.ink, fontSize: 10, fontWeight: '900' }, serviceHint: { color: colors.muted, fontSize: 10 },
  proActions: { flexDirection: 'row', gap: 6 }, outlineButton: { flex: 1, minHeight: 39, alignItems: 'center', justifyContent: 'center', borderWidth: 1, borderColor: '#cfdbed', borderRadius: 11, backgroundColor: colors.white }, outlineText: { color: colors.blueDark, fontSize: 9, fontWeight: '900' }, profileButton: { flex: .75, minHeight: 39, alignItems: 'center', justifyContent: 'center', borderRadius: 11, backgroundColor: '#eaf1ff' }, profileButtonText: { color: colors.blueDark, fontSize: 9, fontWeight: '900' }, requestButton: { flex: 1, minHeight: 39, alignItems: 'center', justifyContent: 'center', borderRadius: 11, backgroundColor: colors.blue }, requestText: { color: colors.white, fontSize: 9, fontWeight: '900' }, disabledButton: { backgroundColor: '#9eabc0' },
  pill: { paddingHorizontal: 12, paddingVertical: 8, borderRadius: 20, backgroundColor: colors.white, borderWidth: 1, borderColor: colors.line }, pillSelected: { backgroundColor: colors.blue, borderColor: colors.blue }, pillText: { color: colors.muted, fontSize: 10, fontWeight: '800' }, pillTextSelected: { color: colors.white },
  panel: { padding: 15, borderRadius: 17, backgroundColor: '#edf4ff', borderWidth: 1, borderColor: '#dce8ff', gap: 6 }, panelGreen: { backgroundColor: '#eaf8f1', borderColor: '#d6f0e1' }, panelOrange: { backgroundColor: '#fff5e8', borderColor: '#ffead0' }, panelTitle: { color: colors.ink, fontSize: 13, fontWeight: '900' },
});
