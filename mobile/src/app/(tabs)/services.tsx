import { useEffect, useMemo, useState } from 'react';
import { Pressable, ScrollView, StyleSheet, View } from 'react-native';
import { LocalizedText as Text, LocalizedTextInput as TextInput } from '@/localized-text';
import { useLanguage } from '@/language-context';
import { useLocalSearchParams, useRouter } from 'expo-router';

import { AppPage, EmptyState } from '@/components/app-page';
import { CustomerHero, FilterPill, ProviderCard, SectionHeading } from '@/components/customer-ui';
import { useAuth } from '@/features/auth/auth-context';
import { useApiData } from '@/features/shared/use-api-data';
import { usePlatformConfig } from '@/features/shared/use-platform-config';
import { apiRequest } from '@/services/api/client';
import { colors } from '@/theme/tokens';

type Pro = { id: number; name: string; profession: string; city: string; rating: number; review_count: number; starting_price: number | null; accepting_requests: boolean; services: { title: string }[]; photo_url?: string | null; location_latitude?: number | null; location_longitude?: number | null };
type ServiceData = { categories: { id: number; name: string }[]; professionals: Pro[]; favorite_provider_ids: number[]; pagination: { total: number; current_page: number; last_page: number } };
export default function ServicesScreen() {
  const { t } = useLanguage();
  const router = useRouter();
  const params = useLocalSearchParams<{ category?: string }>();
  const initialCategory = Array.isArray(params.category) ? params.category[0] : params.category ?? '';
  const [query, setQuery] = useState('');
  const [submittedQuery, setSubmittedQuery] = useState('');
  const [category, setCategory] = useState(initialCategory);
  const [city, setCity] = useState('');
  const [availabilityOnly, setAvailabilityOnly] = useState(false);
  const [highRatedOnly, setHighRatedOnly] = useState(false);
  const [page, setPage] = useState(1);
  const [savedIds, setSavedIds] = useState<number[]>([]);
  const [savingId, setSavingId] = useState<number | null>(null);
  const [notice, setNotice] = useState('');
  const { token } = useAuth();
  const { config, error: configError } = usePlatformConfig();
  const path = useMemo(() => {
    const filters = [submittedQuery && `q=${encodeURIComponent(submittedQuery)}`, category && `category=${encodeURIComponent(category)}`, city && `city=${encodeURIComponent(city)}`, availabilityOnly && 'availability=accepting', highRatedOnly && 'min_rating=4', `page=${page}`].filter(Boolean).join('&');
    return `/api/mobile/customer/services?${filters}`;
  }, [submittedQuery, category, city, availabilityOnly, highRatedOnly, page]);
  const { data, loading, error, reload } = useApiData<ServiceData>(path);
  // eslint-disable-next-line react-hooks/set-state-in-effect -- Initialize saved-provider state from the marketplace API response.
  useEffect(() => { if (data) setSavedIds(data.favorite_provider_ids ?? []); }, [data]);
  // eslint-disable-next-line react-hooks/set-state-in-effect -- Apply the category passed by the home screen.
  useEffect(() => { setCategory(initialCategory); }, [initialCategory]);
  // eslint-disable-next-line react-hooks/set-state-in-effect -- Reset pagination when the search filters change.
  useEffect(() => { setPage(1); }, [submittedQuery, category, city, availabilityOnly, highRatedOnly]);

  const toggleFavorite = async (professional: Pro) => {
    if (!token) return;
    const wasSaved = savedIds.includes(professional.id);
    setSavingId(professional.id); setNotice('');
    try {
      await apiRequest(`/api/mobile/customer/favorites/${professional.id}`, { method: wasSaved ? 'DELETE' : 'PUT' }, token);
      setSavedIds((current) => wasSaved ? current.filter((id) => id !== professional.id) : [...current, professional.id]);
      setNotice(wasSaved ? 'Removed from your saved professionals.' : 'Saved to your favourite professionals.');
    } catch (cause) { setNotice(cause instanceof Error ? cause.message : 'Could not update favourites.'); }
    finally { setSavingId(null); }
  };

  return <AppPage title="Find your professional" subtitle="Compare local professionals, check availability and contact the right person." loading={loading && !data} error={error} onRefresh={reload}>
    <CustomerHero eyebrow="YOUR HOME. YOUR LOCAL EXPERT." title="The right help is closer than you think." body={`${t('Browse verified providers serving')} ${config?.cities.join(', ') ?? t('your local area')}.`} action="Saved professionals" onAction={() => router.push('/profile?section=favorites')} />
    <View style={styles.searchBox}><Text style={styles.searchIcon}>⌕</Text><TextInput value={query} onChangeText={setQuery} onSubmitEditing={() => setSubmittedQuery(query.trim())} placeholder="Try plumber, barber, or a name" placeholderTextColor={colors.muted} style={styles.input} returnKeyType="search" onKeyPress={({ nativeEvent }) => { if (nativeEvent.key === 'Enter') setSubmittedQuery(query.trim()); }} /><Pressable onPress={() => setSubmittedQuery(query.trim())} style={styles.searchButton}><Text style={styles.searchButtonText}>Search</Text></Pressable></View>
    <SectionHeading title="Service" />
    <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={styles.filters}>{[{ name: 'All services' }, ...(data?.categories ?? [])].map((item) => <FilterPill key={item.name} label={item.name} selected={item.name === 'All services' ? !category : category === item.name} onPress={() => setCategory(item.name === 'All services' || category === item.name ? '' : item.name)} />)}</ScrollView>
    <SectionHeading title="Area" />
    {configError ? <Text style={styles.notice}>Could not load service areas: {configError}</Text> : null}
    <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={styles.filters}>{['All areas', ...(config?.cities ?? [])].map((item) => <FilterPill key={item} label={item} selected={(item === 'All areas' && !city) || city === item} onPress={() => setCity(item === 'All areas' || city === item ? '' : item)} />)}</ScrollView>
    <SectionHeading title="More filters" />
    <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={styles.filters}><FilterPill label="Accepting requests" selected={availabilityOnly} onPress={() => setAvailabilityOnly(!availabilityOnly)} /><FilterPill label="Rated 4+ stars" selected={highRatedOnly} onPress={() => setHighRatedOnly(!highRatedOnly)} /></ScrollView>
    <View style={styles.resultBar}><Text style={styles.resultText}>{data?.pagination.total ?? 0} verified professionals</Text>{submittedQuery || category || city || availabilityOnly || highRatedOnly ? <Pressable onPress={() => { setQuery(''); setSubmittedQuery(''); setCategory(''); setCity(''); setAvailabilityOnly(false); setHighRatedOnly(false); }}><Text style={styles.clearText}>Clear filters</Text></Pressable> : null}</View>
    {notice ? <Text style={styles.notice}>{notice}</Text> : null}
    {!loading && !data?.professionals.length ? <EmptyState>No professionals match these filters yet. Try another service or area.</EmptyState> : null}
    {data?.professionals.map((professional) => <ProviderCard key={professional.id} provider={professional} saved={savedIds.includes(professional.id)} onSave={() => { if (savingId !== professional.id) void toggleFavorite(professional); }} onViewProfile={() => router.push({ pathname: '/professional/[providerId]', params: { providerId: String(professional.id) } } as never)} onRequest={() => router.push({ pathname: '/request-to/[providerId]', params: { providerId: String(professional.id), name: professional.name, profession: professional.profession } })} />)}
    {data && data.pagination.last_page > 1 ? <View style={styles.pagination}><Pressable disabled={loading || page <= 1} onPress={() => setPage((current) => Math.max(1, current - 1))} style={[styles.pageButton, (loading || page <= 1) && styles.pageDisabled]}><Text style={styles.pageButtonText}>Previous</Text></Pressable><Text style={styles.pageLabel}>{t('Page')} {data.pagination.current_page} {t('of')} {data.pagination.last_page}</Text><Pressable disabled={loading || page >= data.pagination.last_page} onPress={() => setPage((current) => Math.min(data.pagination.last_page, current + 1))} style={[styles.pageButton, (loading || page >= data.pagination.last_page) && styles.pageDisabled]}><Text style={styles.pageButtonText}>Next</Text></Pressable></View> : null}
  </AppPage>;
}

const styles = StyleSheet.create({
  searchBox: { minHeight: 50, flexDirection: 'row', alignItems: 'center', gap: 8, paddingHorizontal: 10, borderWidth: 1, borderColor: colors.line, borderRadius: 15, backgroundColor: colors.white }, searchIcon: { color: colors.blue, fontSize: 23 }, input: { flex: 1, minWidth: 0, height: 47, color: colors.ink, fontSize: 12 }, searchButton: { minWidth: 67, alignItems: 'center', justifyContent: 'center', paddingVertical: 9, borderRadius: 11, backgroundColor: colors.blue }, searchButtonText: { color: colors.white, fontSize: 10, fontWeight: '900' },
  filters: { gap: 7, paddingRight: 12 }, resultBar: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' }, resultText: { color: colors.ink, fontSize: 11, fontWeight: '900' }, clearText: { color: colors.blue, fontSize: 10, fontWeight: '800' }, notice: { color: colors.blueDark, fontSize: 10, padding: 10, borderRadius: 10, backgroundColor: '#eaf1ff' },
  pagination: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', gap: 8, paddingTop: 4 }, pageButton: { minWidth: 82, alignItems: 'center', paddingVertical: 9, paddingHorizontal: 11, borderRadius: 10, backgroundColor: colors.blue }, pageDisabled: { opacity: 0.45 }, pageButtonText: { color: colors.white, fontSize: 9, fontWeight: '900' }, pageLabel: { color: colors.muted, fontSize: 9, fontWeight: '800' },
});
