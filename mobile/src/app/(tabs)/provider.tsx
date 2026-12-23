import { useEffect } from 'react';
import { Pressable, StyleSheet, View } from 'react-native';
import { LocalizedText as Text } from '@/localized-text';
import { useLanguage } from '@/language-context';
import { useRouter } from 'expo-router';

import { AppPage, DataCard, EmptyState } from '@/components/app-page';
import { SectionHeading, StatCard } from '@/components/customer-ui';
import { useAuth } from '@/features/auth/auth-context';
import { useApiData } from '@/features/shared/use-api-data';
import { colors } from '@/theme/tokens';

type ProviderHome = {
  profile: { name: string; profession: string; city: string; verification_status: string; rating: number; review_count: number; accepting_requests: boolean; bio?: string | null };
  stats: { pending: number; accepted: number; completed: number; earnings: number; active_services: number; unread_messages: number };
  requests: { id: number; service: string; description: string; status: string; customer_name: string; city: string; created_at: string; quoted_price?: number | null }[];
  services: { id: number; title: string; price: number | null; is_active: boolean }[];
};

export default function ProviderDashboardScreen() {
  const { t } = useLanguage();
  const router = useRouter();
  const { user } = useAuth();
  const { data, loading, error, reload } = useApiData<ProviderHome>('/api/mobile/provider/dashboard');
  useEffect(() => { if (user?.role !== 'provider') router.replace('/login'); }, [router, user]);
  const requestCount = data?.stats.pending ?? 0;

  return <AppPage title={`${t('Good morning')}, ${user?.name.split(' ')[0] ?? 'professional'}!`} subtitle="Your local business, organized for a better workday." loading={loading && !data} error={error} onRefresh={reload}>
    <View style={styles.hero}><View style={styles.orb} /><Text style={styles.eyebrow}>YOUR LOCALPRO BUSINESS</Text><Text style={styles.heroTitle}>Good work begins with a great response.</Text><Text style={styles.heroBody}>Keep your availability current and respond to customers from one place.</Text><View style={styles.heroFooter}><View style={styles.verified}><Text style={styles.verifiedText}>{data?.profile.verification_status === 'approved' ? '✓ VERIFIED PROVIDER' : '◷ VERIFICATION PENDING'}</Text></View><Pressable onPress={() => router.push('/profile?section=availability')} style={styles.availability}><View style={[styles.dot, data?.profile.accepting_requests === false && styles.offDot]} /><Text style={styles.availabilityText}>{data?.profile.accepting_requests === false ? 'Paused' : 'Available'}</Text><Text style={styles.chevron}>›</Text></Pressable></View></View>
    <View style={styles.stats}>
      <StatCard icon="▤" tone="orange" value={data?.stats.pending ?? 0} label="New requests" />
      <StatCard icon="◷" tone="green" value={data?.stats.accepted ?? 0} label="Active jobs" />
      <StatCard icon="✓" value={data?.stats.completed ?? 0} label="Completed" />
    </View>
    <Pressable onPress={() => router.push('/earnings')} style={styles.earnings}><View style={styles.earningsIcon}><Text style={styles.moneyGlyph}>GH₵</Text></View><View style={styles.earningsCopy}><Text style={styles.earningsLabel}>Paid earnings</Text><Text style={styles.earningsValue}>GH₵ {(data?.stats.earnings ?? 0).toFixed(2)}</Text></View><View style={styles.earningsArrow}><Text style={styles.arrow}>›</Text></View></Pressable>
    <SectionHeading title="Your workbench" />
    <View style={styles.actionGrid}>{[
      { icon: '▤', title: 'Manage requests', sub: `${requestCount} waiting for a reply`, route: '/requests', color: '#fff1dc' },
      { icon: '⚒', title: 'My services', sub: `${data?.stats.active_services ?? 0} listings active`, route: '/provider-services', color: '#e6f7ef' },
      { icon: '◷', title: 'Working hours', sub: 'Set your weekly availability', route: '/profile?section=availability', color: '#eaf1ff' },
      { icon: '✉', title: 'Messages', sub: `${data?.stats.unread_messages ?? 0} unread conversations`, route: '/messages', color: '#f3eaff' },
    ].map((item) => <Pressable key={item.title} onPress={() => router.push(item.route as '/requests' | '/provider-services' | '/messages' | '/profile?section=availability')} style={styles.action}><View style={[styles.actionIcon, { backgroundColor: item.color }]}><Text style={styles.actionGlyph}>{item.icon}</Text></View><Text style={styles.actionTitle}>{item.title}</Text><Text style={styles.actionSub}>{item.sub}</Text><Text style={styles.actionArrow}>Open ›</Text></Pressable>)}</View>
    <SectionHeading title="Latest requests" action="View all ›" onAction={() => router.push('/requests')} />
    {!data?.requests.length ? <EmptyState>Customer requests will appear here. Keep your service listings and availability up to date.</EmptyState> : data.requests.slice(0, 4).map((item) => <DataCard key={item.id} title={`${item.service} · ${item.customer_name}`} subtitle={`${item.city}, Volta Region · ${item.status.replace('_', ' ')}${item.description ? ` · ${item.description}` : ''}`} trailing="Respond ›" onPress={() => router.push('/requests')} />)}
    <View style={styles.profileFooter}><View style={styles.miniAvatar}><Text style={styles.miniInitial}>{user?.name.charAt(0).toUpperCase()}</Text></View><View style={styles.profileCopy}><Text style={styles.profileName}>{data?.profile.name ?? user?.name}</Text><Text style={styles.profileMeta}>{data?.profile.profession ?? user?.profession} · ★ {Number(data?.profile.rating ?? 0).toFixed(1)} ({data?.profile.review_count ?? 0})</Text></View><Pressable onPress={() => router.push('/profile')}><Text style={styles.profileLink}>Profile ›</Text></Pressable></View>
  </AppPage>;
}

const styles = StyleSheet.create({
  hero: { overflow: 'hidden', position: 'relative', minHeight: 205, justifyContent: 'center', padding: 19, borderRadius: 22, backgroundColor: '#0c4136' }, orb: { position: 'absolute', width: 200, height: 200, borderRadius: 100, right: -55, top: -77, backgroundColor: '#087b67', opacity: .78 }, eyebrow: { color: '#a8e0ce', fontSize: 8, fontWeight: '900', letterSpacing: 1.4 }, heroTitle: { color: colors.white, fontSize: 23, lineHeight: 28, fontWeight: '900', maxWidth: 300, marginTop: 8 }, heroBody: { color: '#d2e9e2', fontSize: 10, lineHeight: 15, maxWidth: 285, marginTop: 7 }, heroFooter: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', marginTop: 15 }, verified: { paddingVertical: 7, paddingHorizontal: 10, borderRadius: 16, backgroundColor: '#087b67' }, verifiedText: { color: colors.white, fontSize: 8, fontWeight: '900' }, availability: { flexDirection: 'row', alignItems: 'center', gap: 6, padding: 8, borderRadius: 12, backgroundColor: 'rgba(255,255,255,.13)' }, dot: { width: 7, height: 7, borderRadius: 4, backgroundColor: '#2be09c' }, offDot: { backgroundColor: '#ffc34d' }, availabilityText: { color: colors.white, fontSize: 9, fontWeight: '800' }, chevron: { color: colors.white, fontSize: 15 },
  stats: { flexDirection: 'row', gap: 8 }, earnings: { flexDirection: 'row', alignItems: 'center', gap: 11, padding: 14, borderRadius: 17, backgroundColor: '#e7f8f1', borderWidth: 1, borderColor: '#d8f0e5' }, earningsIcon: { width: 43, height: 43, borderRadius: 15, alignItems: 'center', justifyContent: 'center', backgroundColor: colors.white }, moneyGlyph: { color: '#087b67', fontSize: 11, fontWeight: '900' }, earningsCopy: { flex: 1 }, earningsLabel: { color: '#4c7769', fontSize: 9 }, earningsValue: { color: '#087b67', fontSize: 17, fontWeight: '900', marginTop: 3 }, earningsArrow: { width: 29, height: 29, alignItems: 'center', justifyContent: 'center', borderRadius: 10, backgroundColor: colors.white }, arrow: { color: '#087b67', fontSize: 19, lineHeight: 22 },
  actionGrid: { flexDirection: 'row', flexWrap: 'wrap', gap: 9 }, action: { width: '48%', flexGrow: 1, padding: 12, borderRadius: 16, borderWidth: 1, borderColor: colors.line, backgroundColor: colors.white }, actionIcon: { width: 32, height: 32, borderRadius: 11, alignItems: 'center', justifyContent: 'center' }, actionGlyph: { color: '#087b67', fontSize: 17, fontWeight: '900' }, actionTitle: { color: colors.ink, fontSize: 10, fontWeight: '900', marginTop: 9 }, actionSub: { color: colors.muted, fontSize: 8, marginTop: 4 }, actionArrow: { color: '#087b67', fontSize: 9, fontWeight: '900', marginTop: 8 }, profileFooter: { flexDirection: 'row', alignItems: 'center', gap: 9, padding: 11, borderRadius: 14, backgroundColor: colors.white, borderWidth: 1, borderColor: colors.line }, miniAvatar: { width: 35, height: 35, borderRadius: 12, alignItems: 'center', justifyContent: 'center', backgroundColor: '#e6f7ef' }, miniInitial: { color: '#087b67', fontWeight: '900' }, profileCopy: { flex: 1 }, profileName: { color: colors.ink, fontSize: 10, fontWeight: '900' }, profileMeta: { color: colors.muted, fontSize: 8, marginTop: 3 }, profileLink: { color: '#087b67', fontSize: 9, fontWeight: '900' },
});
