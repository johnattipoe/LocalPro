import { useEffect, useState } from 'react';
import { Pressable, ScrollView, StyleSheet, View } from 'react-native';
import { LocalizedText as Text } from '@/localized-text';
import { useLanguage } from '@/language-context';
import { useRouter } from 'expo-router';

import { AppPage, DataCard, EmptyState } from '@/components/app-page';
import { CustomerHero, ProviderCard, SectionHeading, StatCard } from '@/components/customer-ui';
import { useAuth } from '@/features/auth/auth-context';
import { useApiData } from '@/features/shared/use-api-data';
import { apiRequest } from '@/services/api/client';
import { colors } from '@/theme/tokens';

type Pro = { id: number; name: string; profession: string; city: string; rating: number; review_count: number; starting_price: number | null; accepting_requests: boolean; services: { title: string }[]; location_latitude?: number | null; location_longitude?: number | null };
type HomeData = {
  stats: { open_requests: number; completed: number; upcoming: number; unread_messages: number };
  categories: { id: number; name: string; slug: string }[];
  professionals: Pro[];
  favorite_provider_ids: number[];
  requests: { id: number; service: string; status: string; provider_name: string | null; created_at: string }[];
};

const serviceMarks: Record<string, string> = { plumbing: '⌁', electrician: 'ϟ', electrical: 'ϟ', barber: '✂', cleaning: '✧', carpentry: '⌁', painting: '◩', mechanic: '⚙' };

export default function CustomerHomeScreen() {
  const { t } = useLanguage();
  const router = useRouter();
  const { user, token } = useAuth();
  const { data, loading, error, reload } = useApiData<HomeData>('/api/mobile/customer/home');
  const [savedIds, setSavedIds] = useState<number[]>([]);
  const [savingId, setSavingId] = useState<number | null>(null);
  const [favoriteError, setFavoriteError] = useState('');
  // eslint-disable-next-line react-hooks/set-state-in-effect -- Initialize saved-provider state from the customer API response.
  useEffect(() => { if (data) setSavedIds(data.favorite_provider_ids ?? []); }, [data]);
  useEffect(() => { if (user?.role !== 'customer') router.replace('/login'); }, [router, user]);

  const toggleFavorite = async (provider: Pro) => {
    if (!token) return;
    const saved = savedIds.includes(provider.id);
    setSavingId(provider.id); setFavoriteError('');
    try {
      await apiRequest(`/api/mobile/customer/favorites/${provider.id}`, { method: saved ? 'DELETE' : 'PUT' }, token);
      setSavedIds((ids) => saved ? ids.filter((id) => id !== provider.id) : [...ids, provider.id]);
    } catch (cause) { setFavoriteError(cause instanceof Error ? cause.message : 'Could not update saved professionals.'); }
    finally { setSavingId(null); }
  };

  return <AppPage title={`${t('Good morning')}, ${user?.name.split(' ')[0] ?? 'there'}!`} subtitle="A little local help can make a big difference." loading={loading && !data} error={error} onRefresh={reload}>
    <CustomerHero eyebrow="YOUR NEIGHBOURHOOD, CONNECTED" title="Find good people for the work ahead." body="Discover trusted local professionals across Ho and the Volta Region." action="Explore professionals" onAction={() => router.push('/services')} />
    <View style={styles.stats}>
      <StatCard icon="⌕" value={data?.stats.open_requests ?? 0} label="Active requests" />
      <StatCard icon="▣" tone="orange" value={data?.stats.upcoming ?? 0} label="Upcoming jobs" />
      <StatCard icon="✉" tone="green" value={data?.stats.unread_messages ?? 0} label="Unread messages" />
    </View>
    <SectionHeading title="Explore a service" action="All services ›" onAction={() => router.push('/services')} />
    <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={styles.categoryRail}>
      {(data?.categories ?? []).map((category) => <Pressable key={category.id} onPress={() => router.push({ pathname: '/services', params: { category: category.name } })} style={({ pressed }) => [styles.categoryCard, pressed && styles.pressed]}>
        <View style={styles.categoryIcon}><Text style={styles.categoryGlyph}>{serviceMarks[category.slug] ?? '✦'}</Text></View><Text style={styles.categoryName} numberOfLines={1}>{category.name}</Text><Text style={styles.categoryGo}>See local pros  ›</Text>
      </Pressable>)}
    </ScrollView>
    <SectionHeading title="Available near you" action="See all ›" onAction={() => router.push('/services')} />
    {favoriteError ? <Text style={styles.error}>{favoriteError}</Text> : null}
    {!loading && !data?.professionals.length ? <EmptyState>New verified professionals will appear here as they join LocalPro.</EmptyState> : null}
    {data?.professionals.slice(0, 4).map((professional) => <ProviderCard key={professional.id} provider={professional} saved={savedIds.includes(professional.id)} onSave={() => { if (savingId !== professional.id) void toggleFavorite(professional); }} onViewProfile={() => router.push({ pathname: '/professional/[providerId]', params: { providerId: String(professional.id) } } as never)} onRequest={() => router.push({ pathname: '/request-to/[providerId]', params: { providerId: String(professional.id), name: professional.name, profession: professional.profession } })} />)}
    <SectionHeading title="Your latest activity" action="View requests ›" onAction={() => router.push('/requests')} />
    {!data?.requests.length ? <DataCard title="Your first request starts here" subtitle="Choose a professional and tell them what you need done." trailing="Browse ›" onPress={() => router.push('/services')} /> : data.requests.slice(0, 3).map((item) => <DataCard key={item.id} title={item.service} subtitle={`${item.provider_name ?? 'Waiting for a professional'}  ·  ${item.status.replace('_', ' ')}`} trailing="Open ›" onPress={() => router.push('/requests')} />)}
    <View style={styles.promise}><Text style={styles.promiseIcon}>✓</Text><View style={styles.promiseCopy}><Text style={styles.promiseTitle}>Local help, with peace of mind</Text><Text style={styles.promiseBody}>Verified professionals, clear communication and service details saved to your account.</Text></View></View>
  </AppPage>;
}

const styles = StyleSheet.create({
  stats: { flexDirection: 'row', gap: 8 }, categoryRail: { gap: 9, paddingVertical: 2, paddingRight: 14 }, categoryCard: { width: 132, padding: 12, borderRadius: 17, backgroundColor: colors.white, borderWidth: 1, borderColor: colors.line }, categoryIcon: { width: 34, height: 34, borderRadius: 12, backgroundColor: '#fff1dc', alignItems: 'center', justifyContent: 'center' }, categoryGlyph: { color: colors.orange, fontWeight: '900', fontSize: 20 }, categoryName: { color: colors.ink, fontSize: 11, fontWeight: '900', marginTop: 10 }, categoryGo: { color: colors.muted, fontSize: 9, marginTop: 4 }, pressed: { opacity: .82, transform: [{ scale: .98 }] }, error: { color: '#a12b20', fontSize: 11 },
  promise: { flexDirection: 'row', gap: 11, padding: 15, borderRadius: 17, backgroundColor: '#eaf8f1', alignItems: 'center' }, promiseIcon: { color: colors.white, backgroundColor: colors.green, width: 30, height: 30, textAlign: 'center', textAlignVertical: 'center', borderRadius: 15, overflow: 'hidden', fontWeight: '900' }, promiseCopy: { flex: 1 }, promiseTitle: { color: '#176542', fontSize: 11, fontWeight: '900' }, promiseBody: { color: '#54816b', fontSize: 10, lineHeight: 15, marginTop: 3 },
});
