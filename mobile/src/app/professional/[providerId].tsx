import { useEffect, useState } from 'react';
import { ActivityIndicator, Image, Linking, Pressable, StyleSheet, View } from 'react-native';
import { LocalizedText as Text } from '@/localized-text';
import { formatLocaleDate, useLanguage } from '@/language-context';
import { useLocalSearchParams, useRouter } from 'expo-router';

import { AppPage, EmptyState } from '@/components/app-page';
import { money, SectionHeading } from '@/components/customer-ui';
import { useAuth } from '@/features/auth/auth-context';
import { useApiData } from '@/features/shared/use-api-data';
import { apiRequest } from '@/services/api/client';
import { colors } from '@/theme/tokens';

type Service = { id: number; title: string; description: string | null; price: number | null; pricing_type: string; is_active: boolean };
type Review = { id: number; customer: string; service: string; rating: number; comment: string | null; created_at: string | null };
type Professional = { id: number; name: string; profession: string; city: string; region: string; photo_url: string | null; rating: number; review_count: number; starting_price: number | null; accepting_requests: boolean; service_mode: string; location_latitude: number | null; location_longitude: number | null; bio: string | null; years_experience: number | null; experience_summary: string | null; service_area: string | null; location_address: string | null; availability: { days?: string[]; start?: string | null; end?: string | null } | null; member_since: string | null; services: Service[] };
type ProfileData = { professional: Professional; reviews: Review[]; reviews_pagination: { current_page: number; last_page: number; total: number }; is_favorite: boolean };

export default function PublicProfessionalScreen() {
  const { locale } = useLanguage();
  const params = useLocalSearchParams<{ providerId: string }>();
  const providerId = Array.isArray(params.providerId) ? params.providerId[0] : params.providerId;
  const router = useRouter();
  const { token } = useAuth();
  const { data, loading, error, reload } = useApiData<ProfileData>(`/api/mobile/customer/professionals/${encodeURIComponent(providerId ?? '')}`);
  const [favorite, setFavorite] = useState(false);
  const [busy, setBusy] = useState(false);
  const [reviews, setReviews] = useState<Review[]>([]);
  const [reviewPage, setReviewPage] = useState(1);
  const [loadingMoreReviews, setLoadingMoreReviews] = useState(false);
  const [reviewsError, setReviewsError] = useState('');
  const [notice, setNotice] = useState('');
  const professional = data?.professional;

  useEffect(() => {
    if (!data) return;
    // eslint-disable-next-line react-hooks/set-state-in-effect -- Sync the saved state with the public profile response.
    setFavorite(data.is_favorite);
    setReviews(data.reviews);
    setReviewPage(data.reviews_pagination.current_page);
    setReviewsError('');
  }, [data]);

  const loadMoreReviews = async () => {
    if (!token || !data || loadingMoreReviews || reviewPage >= data.reviews_pagination.last_page) return;
    setLoadingMoreReviews(true); setReviewsError('');
    try {
      const result = await apiRequest<ProfileData>(`/api/mobile/customer/professionals/${encodeURIComponent(providerId ?? '')}?page=${reviewPage + 1}`, {}, token);
      setReviews((current) => {
        const ids = new Set(current.map((review) => review.id));
        return [...current, ...result.reviews.filter((review) => !ids.has(review.id))];
      });
      setReviewPage(result.reviews_pagination.current_page);
    } catch (cause) { setReviewsError(cause instanceof Error ? cause.message : 'Could not load more reviews.'); }
    finally { setLoadingMoreReviews(false); }
  };

  const toggleFavorite = async () => {
    if (!token || !professional || busy) return;
    setBusy(true); setNotice('');
    try {
      await apiRequest(`/api/mobile/customer/favorites/${professional.id}`, { method: favorite ? 'DELETE' : 'PUT' }, token);
      setFavorite(!favorite);
      setNotice(favorite ? 'Removed from your saved professionals.' : 'Saved to your favourite professionals.');
    } catch (cause) { setNotice(cause instanceof Error ? cause.message : 'Could not update your saved professionals.'); }
    finally { setBusy(false); }
  };

  const requestService = () => {
    if (!professional) return;
    router.push({ pathname: '/request-to/[providerId]', params: { providerId: String(professional.id), name: professional.name, profession: professional.profession } });
  };

  const getDirections = async () => {
    if (!professional) return;
    const destination = professional.location_latitude != null && professional.location_longitude != null
      ? `${professional.location_latitude},${professional.location_longitude}`
      : [professional.location_address, professional.city, professional.region || 'Volta Region', 'Ghana'].filter(Boolean).join(', ');
    try { await Linking.openURL(`https://www.google.com/maps/dir/?api=1&destination=${encodeURIComponent(destination)}`); }
    catch { setNotice('Could not open Maps on this device.'); }
  };

  return <AppPage title={professional?.name ?? 'Professional profile'} subtitle="Learn about this verified LocalPro professional and the services they offer." loading={loading && !data} error={error} onRefresh={reload}>
    {professional ? <>
      <View style={styles.hero}>
        {professional.photo_url ? <Image source={{ uri: professional.photo_url }} style={styles.photo} /> : <View style={styles.photoFallback}><Text style={styles.initial}>{professional.name.trim().charAt(0).toUpperCase()}</Text></View>}
        <View style={styles.identity}><View style={styles.verified}><Text style={styles.verifiedText}>✓ VERIFIED PROFESSIONAL</Text></View><Text style={styles.name}>{professional.name}</Text><Text style={styles.trade}>{professional.profession} · {professional.city}, {professional.region}</Text><Text style={styles.rating}>★ {Number(professional.rating).toFixed(1)} <Text style={styles.reviewCount}>({professional.review_count} reviews)</Text></Text><Text style={styles.memberSince}>LocalPro member since {professional.member_since ? new Date(professional.member_since).getFullYear() : '—'}</Text></View>
      </View>
      <View style={styles.statusRow}><View style={[styles.availability, !professional.accepting_requests && styles.unavailable]}><View style={[styles.dot, !professional.accepting_requests && styles.dotOff]} /><Text style={[styles.availabilityText, !professional.accepting_requests && styles.textOff]}>{professional.accepting_requests ? 'Accepting new requests' : 'Not accepting requests'}</Text></View><Text style={styles.startingPrice}>{professional.starting_price == null ? 'Quote on request' : `From ${money(professional.starting_price)}`}</Text></View>
      <View style={styles.actions}><Pressable onPress={() => void toggleFavorite()} disabled={busy} style={styles.favorite}><Text style={styles.favoriteText}>{busy ? 'Saving…' : favorite ? '♥ Saved' : '♡ Save'}</Text></Pressable><Pressable onPress={() => void getDirections()} style={styles.directions}><Text style={styles.directionsText}>Get directions</Text></Pressable><Pressable onPress={requestService} disabled={!professional.accepting_requests} style={[styles.request, !professional.accepting_requests && styles.disabled]}><Text style={styles.requestText}>{professional.accepting_requests ? 'Request service' : 'Unavailable'}</Text></Pressable></View>
      {notice ? <Text style={[styles.notice, notice.toLowerCase().includes('could not') && styles.noticeError]}>{notice}</Text> : null}
      <View style={styles.panel}><SectionHeading title="About this professional" /><Text style={styles.bio}>{professional.bio || 'This professional has not added an introduction yet.'}</Text>{professional.years_experience != null ? <Detail label="Experience" value={`${professional.years_experience} years`} /> : null}{professional.experience_summary ? <Detail label="Training and experience" value={professional.experience_summary} /> : null}{professional.service_area ? <Detail label="Areas served" value={professional.service_area} /> : null}<Detail label="Service arrangement" value={professional.service_mode === 'provider_location' ? 'Customers visit the professional' : professional.service_mode === 'customer_location' ? 'The professional travels to customers' : 'Both customer and professional locations'} />{professional.availability?.days?.length ? <Detail label="Usual availability" value={`${professional.availability.days.join(', ')}${professional.availability.start && professional.availability.end ? ` · ${professional.availability.start}–${professional.availability.end}` : ''}`} /> : null}</View>
      <View style={styles.panel}><SectionHeading title="Services offered" />{!professional.services.length ? <EmptyState>Service listings are not available yet. You can still request a quote.</EmptyState> : professional.services.map((service) => <View key={service.id} style={styles.service}><View style={styles.serviceCopy}><Text style={styles.serviceTitle}>{service.title}</Text>{service.description ? <Text style={styles.serviceDescription}>{service.description}</Text> : null}</View><Text style={styles.servicePrice}>{service.pricing_type === 'quote' ? 'Quote first' : `${service.pricing_type === 'hourly' ? 'From ' : ''}${money(service.price)}${service.pricing_type === 'hourly' ? ' / hr' : ''}`}</Text></View>)}</View>
      <View style={styles.panel}><SectionHeading title="Customer reviews" action={data.reviews_pagination.total ? `${data.reviews_pagination.total} total` : undefined} />{!reviews.length ? <EmptyState>No published reviews yet. Customers can share feedback after a completed job.</EmptyState> : reviews.map((review) => <View key={review.id} style={styles.review}><View style={styles.reviewTop}><View style={styles.reviewAvatar}><Text style={styles.reviewInitial}>{review.customer.charAt(0).toUpperCase()}</Text></View><View style={styles.reviewCopy}><Text style={styles.reviewName}>{review.customer}</Text><Text style={styles.reviewService}>{review.service}</Text></View><Text style={styles.stars}>{'★'.repeat(review.rating)}<Text style={styles.emptyStars}>{'★'.repeat(Math.max(0, 5 - review.rating))}</Text></Text></View>{review.comment ? <Text style={styles.comment}>{review.comment}</Text> : null}<Text style={styles.reviewDate}>{review.created_at ? formatLocaleDate(review.created_at, locale) : ''}</Text></View>)}{reviewsError ? <Text style={styles.reviewsError}>{reviewsError}</Text> : null}{reviewPage < data.reviews_pagination.last_page ? <Pressable onPress={() => void loadMoreReviews()} disabled={loadingMoreReviews} style={[styles.loadMore, loadingMoreReviews && styles.loadMoreDisabled]}>{loadingMoreReviews ? <ActivityIndicator color={colors.white} size="small" /> : <Text style={styles.loadMoreText}>Load more reviews</Text>}</Pressable> : null}</View>
    </> : null}
  </AppPage>;
}

function Detail({ label, value }: { label: string; value: string }) {
  return <View style={styles.detail}><Text style={styles.detailLabel}>{label}</Text><Text style={styles.detailValue}>{value}</Text></View>;
}

const styles = StyleSheet.create({
  hero: { flexDirection: 'row', alignItems: 'center', gap: 13, padding: 15, borderRadius: 20, backgroundColor: '#103d34' }, photo: { width: 83, height: 83, borderRadius: 26, borderWidth: 3, borderColor: '#b9ead9' }, photoFallback: { width: 83, height: 83, borderRadius: 26, alignItems: 'center', justifyContent: 'center', backgroundColor: '#d9f8ec' }, initial: { color: '#087b67', fontSize: 30, fontWeight: '900' }, identity: { flex: 1 }, verified: { alignSelf: 'flex-start', paddingHorizontal: 8, paddingVertical: 5, borderRadius: 10, backgroundColor: '#0b9c74' }, verifiedText: { color: colors.white, fontSize: 7, fontWeight: '900', letterSpacing: .5 }, name: { color: colors.white, fontSize: 16, fontWeight: '900', marginTop: 7 }, trade: { color: '#d1e9e1', fontSize: 10, marginTop: 3 }, rating: { color: '#ffc64e', fontSize: 11, fontWeight: '900', marginTop: 5 }, reviewCount: { color: '#d1e9e1', fontWeight: '600' }, memberSince: { color: '#a9d4c7', fontSize: 8, marginTop: 4 },
  statusRow: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', gap: 8 }, availability: { flexDirection: 'row', alignItems: 'center', gap: 6, paddingHorizontal: 9, paddingVertical: 7, borderRadius: 20, backgroundColor: '#e6f7ef' }, dot: { width: 7, height: 7, borderRadius: 4, backgroundColor: '#14975d' }, availabilityText: { color: '#147348', fontSize: 9, fontWeight: '900' }, unavailable: { backgroundColor: '#f1f3f6' }, dotOff: { backgroundColor: '#8b96a7' }, textOff: { color: colors.muted }, startingPrice: { color: colors.ink, fontSize: 10, fontWeight: '900' },
  actions: { flexDirection: 'row', gap: 7 }, favorite: { minHeight: 40, paddingHorizontal: 10, alignItems: 'center', justifyContent: 'center', borderRadius: 11, backgroundColor: '#fff0f2' }, favoriteText: { color: '#bd3855', fontSize: 9, fontWeight: '900' }, directions: { flex: 1, minHeight: 40, alignItems: 'center', justifyContent: 'center', borderWidth: 1, borderColor: colors.line, borderRadius: 11, backgroundColor: colors.white }, directionsText: { color: colors.blueDark, fontSize: 9, fontWeight: '900' }, request: { flex: 1.2, minHeight: 40, alignItems: 'center', justifyContent: 'center', borderRadius: 11, backgroundColor: colors.blue }, requestText: { color: colors.white, fontSize: 9, fontWeight: '900' }, disabled: { opacity: .5 }, notice: { padding: 9, borderRadius: 10, color: '#176b49', backgroundColor: '#e9f8f0', fontSize: 9 }, noticeError: { color: '#a12b20', backgroundColor: '#fff1ef' },
  panel: { padding: 14, borderRadius: 18, borderWidth: 1, borderColor: colors.line, backgroundColor: colors.white, gap: 10 }, bio: { color: '#53627a', fontSize: 11, lineHeight: 17 }, detail: { paddingVertical: 7, borderTopWidth: 1, borderTopColor: '#edf0f5' }, detailLabel: { color: colors.muted, fontSize: 8, fontWeight: '800' }, detailValue: { color: colors.ink, fontSize: 10, lineHeight: 15, marginTop: 3 }, service: { flexDirection: 'row', alignItems: 'center', gap: 9, paddingVertical: 10, borderTopWidth: 1, borderTopColor: '#edf0f5' }, serviceCopy: { flex: 1 }, serviceTitle: { color: colors.ink, fontSize: 10, fontWeight: '900' }, serviceDescription: { color: colors.muted, fontSize: 8, lineHeight: 13, marginTop: 3 }, servicePrice: { color: colors.blueDark, fontSize: 8, fontWeight: '900' },
  review: { paddingVertical: 10, borderTopWidth: 1, borderTopColor: '#edf0f5', gap: 6 }, reviewTop: { flexDirection: 'row', alignItems: 'center', gap: 8 }, reviewAvatar: { width: 31, height: 31, borderRadius: 11, alignItems: 'center', justifyContent: 'center', backgroundColor: '#eaf1ff' }, reviewInitial: { color: colors.blue, fontSize: 11, fontWeight: '900' }, reviewCopy: { flex: 1 }, reviewName: { color: colors.ink, fontSize: 9, fontWeight: '900' }, reviewService: { color: colors.muted, fontSize: 8, marginTop: 2 }, stars: { color: '#eaa400', fontSize: 9 }, emptyStars: { color: '#d7deea' }, comment: { color: '#53627a', fontSize: 9, lineHeight: 14 }, reviewDate: { color: colors.muted, fontSize: 7, textAlign: 'right' }, reviewsError: { color: '#a12b20', fontSize: 9 }, loadMore: { minHeight: 38, alignItems: 'center', justifyContent: 'center', borderRadius: 10, backgroundColor: colors.blue }, loadMoreText: { color: colors.white, fontSize: 9, fontWeight: '900' }, loadMoreDisabled: { opacity: .6 },
});
