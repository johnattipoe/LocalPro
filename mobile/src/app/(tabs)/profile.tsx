import { useEffect, useState } from 'react';
import { ActivityIndicator, Pressable, StyleSheet, View } from 'react-native';
import { LocalizedText as Text, LocalizedTextInput as TextInput } from '@/localized-text';
import { formatLocaleDate, useLanguage } from '@/language-context';
import { LanguageSelector } from '@/language-selector';
import { useLocalSearchParams, useRouter } from 'expo-router';

import { AppPage, EmptyState } from '@/components/app-page';
import { FilterPill, ProviderCard, SectionHeading } from '@/components/customer-ui';
import { useAuth, LocalProUser } from '@/features/auth/auth-context';
import { useApiData } from '@/features/shared/use-api-data';
import { usePlatformConfig } from '@/features/shared/use-platform-config';
import { ApiError, apiRequest } from '@/services/api/client';
import { colors } from '@/theme/tokens';
import ProviderProfileScreen from '@/features/provider/provider-profile-screen';

type CustomerProfile = { user: { id: number; name: string; email: string; phone: string | null; role: 'customer'; city: string | null; created_at: string | null } };
type Pro = { id: number; name: string; profession: string; city: string; rating: number; review_count: number; starting_price: number | null; accepting_requests: boolean; services: { title: string }[] };
type CustomerReview = { id: number; professional: string; service: string; rating: number; comment: string | null; created_at: string };
type ReviewsData = { reviews: CustomerReview[]; reviews_pagination: { current_page: number; last_page: number; total: number }; review_due_count: number; review_due: { id: number; professional: string; service: string }[] };
export default function ProfileScreen() {
  const { user } = useAuth();
  return user?.role === 'provider' ? <ProviderProfileScreen /> : <CustomerProfileScreen />;
}

function CustomerProfileScreen() {
  const { locale } = useLanguage();
  const router = useRouter();
  const params = useLocalSearchParams<{ section?: string }>();
  const { user, token, signOut, updateUser } = useAuth();
  const { config, error: configError } = usePlatformConfig();
  const [section, setSection] = useState<'account' | 'favorites' | 'reviews'>(params.section === 'favorites' || params.section === 'reviews' ? params.section : 'account');
  const { data, loading, error, reload } = useApiData<CustomerProfile>('/api/mobile/customer/profile');
  const { data: favoriteData, loading: favoritesLoading, error: favoritesError, reload: reloadFavorites } = useApiData<{ professionals: Pro[] }>('/api/mobile/customer/favorites');
  const { data: reviewData, loading: reviewsLoading, error: reviewsError, reload: reloadReviews } = useApiData<ReviewsData>('/api/mobile/customer/reviews');
  const [customerReviews, setCustomerReviews] = useState<CustomerReview[]>([]);
  const [reviewPage, setReviewPage] = useState(1);
  const [loadingMoreReviews, setLoadingMoreReviews] = useState(false);
  const [moreReviewsError, setMoreReviewsError] = useState('');
  const profileUser = data?.user ?? user;
  const reviewDueCount = reviewData?.review_due_count ?? reviewData?.review_due.length ?? 0;
  const [editing, setEditing] = useState(false);
  const [name, setName] = useState('');
  const [email, setEmail] = useState('');
  const [phone, setPhone] = useState('');
  const [city, setCity] = useState('Ho');
  const [busy, setBusy] = useState(false);
  const [notice, setNotice] = useState('');

  useEffect(() => {
    if (!data?.user) return;
  // eslint-disable-next-line react-hooks/set-state-in-effect -- Hydrate editable profile fields after the profile request resolves.
    setName(data.user.name); setEmail(data.user.email); setPhone(data.user.phone ?? ''); setCity(data.user.city ?? 'Ho');
  }, [data?.user]);
  useEffect(() => {
    if (!config?.cities.length || config.cities.includes(city)) return;
  // eslint-disable-next-line react-hooks/set-state-in-effect -- Keep the editable city aligned with the configured service areas.
    setCity(config.cities[0]);
  }, [config, city]);
  useEffect(() => {
  // eslint-disable-next-line react-hooks/set-state-in-effect -- Apply a navigation tab selected by a deep link.
    if (params.section === 'account' || params.section === 'favorites' || params.section === 'reviews') setSection(params.section);
  }, [params.section]);
  useEffect(() => {
    if (!reviewData) return;
  // eslint-disable-next-line react-hooks/set-state-in-effect -- Initialize the paginated review list from the API response.
    setCustomerReviews(reviewData.reviews);
    setReviewPage(reviewData.reviews_pagination.current_page);
    setMoreReviewsError('');
  }, [reviewData]);

  const loadMoreReviews = async () => {
    if (!token || !reviewData || loadingMoreReviews || reviewPage >= reviewData.reviews_pagination.last_page) return;
    setLoadingMoreReviews(true);
    setMoreReviewsError('');
    try {
      const result = await apiRequest<ReviewsData>(`/api/mobile/customer/reviews?page=${reviewPage + 1}`, {}, token);
      setCustomerReviews((current) => {
        const ids = new Set(current.map((review) => review.id));
        return [...current, ...result.reviews.filter((review) => !ids.has(review.id))];
      });
      setReviewPage(result.reviews_pagination.current_page);
    } catch (cause) {
      setMoreReviewsError(cause instanceof Error ? cause.message : 'Could not load more reviews.');
    } finally {
      setLoadingMoreReviews(false);
    }
  };

  const saveProfile = async () => {
    if (!token) return;
    setBusy(true); setNotice('');
    try {
      const response = await apiRequest<{ user?: CustomerProfile['user']; message: string; phone_verification_required?: boolean; challenge_token?: string | null; phone?: string }>('/api/mobile/customer/profile', { method: 'PATCH', body: JSON.stringify({ name: name.trim(), email: email.trim(), phone: phone.trim() || null, city }) }, token);
      if (response.phone_verification_required) {
        if (!response.challenge_token) throw new Error('Your profile was saved, but we could not start phone verification. Please try again.');
        setEditing(false);
        router.push({ pathname: '/verify-phone', params: { challengeToken: response.challenge_token, phone: response.phone ?? phone, phoneChange: '1' } });
        return;
      }
      if (response.user) updateUser({ ...user, ...response.user } as LocalProUser);
      setEditing(false); setNotice(response.message); await reload();
    } catch (cause) { setNotice(cause instanceof ApiError ? Object.values(cause.errors).flat()[0] ?? cause.message : 'Could not save your profile.'); }
    finally { setBusy(false); }
  };

  const logout = async () => { await signOut(); router.replace('/login'); };
  const openProvider = (pro: Pro) => router.push({ pathname: '/request-to/[providerId]', params: { providerId: String(pro.id), name: pro.name, profession: pro.profession } });
  const removeFavorite = async (professional: Pro) => {
    if (!token) return;
    setNotice('');
    try { await apiRequest(`/api/mobile/customer/favorites/${professional.id}`, { method: 'DELETE' }, token); await reloadFavorites(); }
    catch (cause) { setNotice(cause instanceof Error ? cause.message : 'Could not remove this saved professional.'); }
  };

  return <AppPage title="Your LocalPro profile" subtitle="Manage your details, saved professionals and reviews." loading={loading && !data} error={error} onRefresh={() => { void reload(); void reloadFavorites(); void reloadReviews(); }}>
    <LanguageSelector />
    <View style={styles.profileCard}><View style={styles.avatar}><Text style={styles.initial}>{(profileUser?.name ?? 'U').charAt(0).toUpperCase()}</Text></View><View style={styles.profileCopy}><View style={styles.nameLine}><Text style={styles.name}>{profileUser?.name}</Text><View style={styles.customerBadge}><Text style={styles.badgeText}>CUSTOMER</Text></View></View><Text style={styles.email}>{profileUser?.email}</Text><Text style={styles.location}>⌖  {profileUser?.city ?? 'Ho'}, Volta Region</Text></View></View>
    <View style={styles.shortcutRow}>{[{ icon: '⌕', label: 'Requests', route: '/requests' }, { icon: '▦', label: 'Bookings', route: '/bookings' }, { icon: '✉', label: 'Messages', route: '/messages' }].map((item) => <Pressable key={item.label} onPress={() => router.push(item.route as '/requests' | '/bookings' | '/messages')} style={styles.shortcut}><Text style={styles.shortcutIcon}>{item.icon}</Text><Text style={styles.shortcutLabel}>{item.label}</Text></Pressable>)}</View>
    <View style={styles.segmentRail}><FilterPill label="Account" selected={section === 'account'} onPress={() => setSection('account')} /><FilterPill label={`Saved (${favoriteData?.professionals.length ?? 0})`} selected={section === 'favorites'} onPress={() => setSection('favorites')} /><FilterPill label="Reviews" selected={section === 'reviews'} onPress={() => setSection('reviews')} /></View>
    {notice ? <Text style={[styles.notice, notice.toLowerCase().includes('could not') && styles.noticeError]}>{notice}</Text> : null}
    {section === 'account' ? <>
      <View style={styles.accountCard}><SectionHeading title={editing ? 'Edit your details' : 'Account details'} action={editing ? 'Cancel' : 'Edit'} onAction={() => { setEditing(!editing); setNotice(''); }} />
        {editing ? <>
          <Text style={styles.label}>Full name</Text><TextInput value={name} onChangeText={setName} placeholder="Your name" style={styles.input} />
          <Text style={styles.label}>Email address</Text><TextInput value={email} onChangeText={setEmail} keyboardType="email-address" autoCapitalize="none" autoCorrect={false} placeholder="you@example.com" style={styles.input} />
          <Text style={styles.label}>Phone number</Text><TextInput value={phone} onChangeText={setPhone} keyboardType="phone-pad" placeholder="Add a contact number" style={styles.input} />
          <Text style={styles.label}>Your main service area</Text>{configError ? <Text style={styles.errorText}>Could not load service areas: {configError}</Text> : null}<View style={styles.cityRow}>{(config?.cities ?? []).map((item) => <FilterPill key={item} label={item} selected={city === item} onPress={() => setCity(item)} />)}</View>
          <Pressable onPress={() => void saveProfile()} disabled={busy} style={styles.saveButton}>{busy ? <ActivityIndicator color={colors.white} /> : <Text style={styles.saveText}>Save profile</Text>}</Pressable>
        </> : <>
          <ProfileRow label="Name" value={profileUser?.name ?? '—'} /><ProfileRow label="Email" value={profileUser?.email ?? '—'} /><ProfileRow label="Phone" value={profileUser?.phone || 'Not added yet'} /><ProfileRow label="Service area" value={`${profileUser?.city ?? 'Ho'}, Volta Region`} />
        </>}
      </View>
      <View style={styles.safety}><Text style={styles.safetyIcon}>✓</Text><View style={styles.safetyCopy}><Text style={styles.safetyTitle}>Your account is protected</Text><Text style={styles.safetyText}>Your messages and bookings are linked securely to your LocalPro account.</Text></View></View>
      <Pressable onPress={() => void logout()} style={styles.logout}><Text style={styles.logoutText}>Log out of LocalPro</Text></Pressable>
    </> : null}
    {section === 'favorites' ? <>
      <SectionHeading title="Your saved professionals" action="Find more ›" onAction={() => router.push('/services')} />
      {favoritesError ? <Text style={styles.errorText}>{favoritesError}</Text> : null}
      {favoritesLoading && !favoriteData ? <ActivityIndicator color={colors.blue} /> : null}
      {!favoritesLoading && !favoriteData?.professionals.length ? <EmptyState>Tap the heart on any professional to keep them here for next time.</EmptyState> : null}
      {favoriteData?.professionals.map((professional) => <ProviderCard key={professional.id} provider={professional} saved onSave={() => void removeFavorite(professional)} onViewProfile={() => router.push({ pathname: '/professional/[providerId]', params: { providerId: String(professional.id) } } as never)} onRequest={() => openProvider(professional)} />)}
    </> : null}
    {section === 'reviews' ? <>
      <View style={styles.reviewBanner}><Text style={styles.reviewBannerIcon}>★</Text><View><Text style={styles.reviewBannerTitle}>{reviewData?.reviews_pagination.total ?? customerReviews.length} reviews shared</Text><Text style={styles.reviewBannerText}>Your feedback helps local professionals grow.</Text></View></View>
      <SectionHeading title="Your feedback" action={reviewDueCount ? `${reviewDueCount} to review` : undefined} onAction={() => router.push({ pathname: '/requests', params: { filter: 'completed' } })} />
      {reviewDueCount ? <Pressable onPress={() => router.push({ pathname: '/requests', params: { filter: 'completed' } })} style={styles.reviewDue}><Text style={styles.dueIcon}>✦</Text><Text style={styles.dueText}>{reviewDueCount} completed job{reviewDueCount === 1 ? '' : 's'} waiting for your review.</Text><Text style={styles.dueArrow}>›</Text></Pressable> : null}
      {reviewsError ? <Text style={styles.errorText}>{reviewsError}</Text> : null}
      {reviewsLoading && !reviewData ? <ActivityIndicator color={colors.blue} /> : null}
      {!reviewsLoading && !customerReviews.length ? <EmptyState>After a job is complete, leave a review from the Requests tab.</EmptyState> : null}
      {customerReviews.map((review) => <View key={review.id} style={styles.reviewCard}><View style={styles.reviewTop}><View style={styles.reviewAvatar}><Text style={styles.initial}>{review.professional.charAt(0)}</Text></View><View style={styles.reviewCopy}><Text style={styles.reviewPro}>{review.professional}</Text><Text style={styles.reviewService}>{review.service}</Text></View><Text style={styles.stars}>{'★'.repeat(review.rating)}<Text style={styles.unfilled}>{'★'.repeat(5 - review.rating)}</Text></Text></View>{review.comment ? <Text style={styles.comment}>{review.comment}</Text> : null}<Text style={styles.reviewDate}>{formatLocaleDate(review.created_at, locale)}</Text></View>)}
      {moreReviewsError ? <Text style={styles.errorText}>{moreReviewsError}</Text> : null}
      {reviewData && reviewPage < reviewData.reviews_pagination.last_page ? <Pressable onPress={() => void loadMoreReviews()} disabled={loadingMoreReviews} style={[styles.reviewsLoadMore, loadingMoreReviews && styles.reviewsLoadMoreDisabled]}>{loadingMoreReviews ? <ActivityIndicator color={colors.white} size="small" /> : <Text style={styles.saveText}>Load more reviews</Text>}</Pressable> : null}
    </> : null}
  </AppPage>;
}

function ProfileRow({ label, value }: { label: string; value: string }) { return <View style={styles.profileRow}><Text style={styles.rowLabel}>{label}</Text><Text style={styles.rowValue}>{value}</Text></View>; }

const styles = StyleSheet.create({
  profileCard: { flexDirection: 'row', alignItems: 'center', gap: 13, padding: 16, borderRadius: 20, backgroundColor: '#104cc0' }, avatar: { width: 58, height: 58, borderRadius: 20, alignItems: 'center', justifyContent: 'center', backgroundColor: '#ffffff' }, initial: { color: colors.blue, fontWeight: '900', fontSize: 23 }, profileCopy: { flex: 1 }, nameLine: { flexDirection: 'row', alignItems: 'center', flexWrap: 'wrap', gap: 7 }, name: { color: colors.white, fontSize: 16, fontWeight: '900' }, customerBadge: { paddingHorizontal: 7, paddingVertical: 4, borderRadius: 10, backgroundColor: 'rgba(255,255,255,.18)' }, badgeText: { color: colors.white, fontSize: 7, fontWeight: '900', letterSpacing: .7 }, email: { color: '#d6e4ff', fontSize: 10, marginTop: 4 }, location: { color: '#e7efff', fontSize: 10, marginTop: 5 },
  shortcutRow: { flexDirection: 'row', gap: 8 }, shortcut: { flex: 1, alignItems: 'center', gap: 6, paddingVertical: 12, borderRadius: 15, borderWidth: 1, borderColor: colors.line, backgroundColor: colors.white }, shortcutIcon: { color: colors.blue, fontSize: 20 }, shortcutLabel: { color: colors.ink, fontSize: 9, fontWeight: '800' }, segmentRail: { flexDirection: 'row', gap: 6, flexWrap: 'wrap' }, notice: { color: '#17744a', fontSize: 11, padding: 10, borderRadius: 10, backgroundColor: '#eaf8f1' }, noticeError: { color: '#a12b20', backgroundColor: '#fff1ef' }, accountCard: { padding: 14, gap: 11, borderRadius: 17, borderWidth: 1, borderColor: colors.line, backgroundColor: colors.white }, profileRow: { flexDirection: 'row', justifyContent: 'space-between', gap: 12, paddingVertical: 7, borderBottomWidth: 1, borderBottomColor: '#eff2f7' }, rowLabel: { color: colors.muted, fontSize: 10 }, rowValue: { color: colors.ink, fontSize: 10, fontWeight: '800', textAlign: 'right', flexShrink: 1 }, label: { color: colors.ink, fontSize: 10, fontWeight: '800', marginBottom: -6 }, input: { minHeight: 43, borderWidth: 1, borderColor: colors.line, borderRadius: 11, paddingHorizontal: 11, color: colors.ink, fontSize: 12 }, cityRow: { flexDirection: 'row', flexWrap: 'wrap', gap: 6 }, saveButton: { minHeight: 44, alignItems: 'center', justifyContent: 'center', borderRadius: 11, backgroundColor: colors.blue }, saveText: { color: colors.white, fontSize: 11, fontWeight: '900' }, safety: { flexDirection: 'row', gap: 10, padding: 13, borderRadius: 15, backgroundColor: '#eaf8f1' }, safetyIcon: { width: 25, height: 25, textAlign: 'center', textAlignVertical: 'center', borderRadius: 13, overflow: 'hidden', color: colors.white, backgroundColor: colors.green, fontWeight: '900' }, safetyCopy: { flex: 1 }, safetyTitle: { color: '#176542', fontSize: 10, fontWeight: '900' }, safetyText: { color: '#54816b', fontSize: 9, lineHeight: 14, marginTop: 3 }, logout: { minHeight: 45, justifyContent: 'center', alignItems: 'center', borderWidth: 1, borderColor: '#ffd8d4', borderRadius: 12, backgroundColor: '#fff8f7' }, logoutText: { color: '#a12b20', fontSize: 11, fontWeight: '900' }, errorText: { color: '#a12b20', fontSize: 10 },
  reviewBanner: { flexDirection: 'row', alignItems: 'center', gap: 10, padding: 13, borderRadius: 15, backgroundColor: '#fff5e8' }, reviewBannerIcon: { color: '#eea000', fontSize: 22 }, reviewBannerTitle: { color: colors.ink, fontSize: 11, fontWeight: '900' }, reviewBannerText: { color: colors.muted, fontSize: 9, marginTop: 3 }, reviewDue: { flexDirection: 'row', alignItems: 'center', gap: 8, padding: 12, borderRadius: 13, backgroundColor: '#eaf1ff' }, dueIcon: { color: colors.blue, fontSize: 17 }, dueText: { flex: 1, color: colors.blueDark, fontSize: 10, fontWeight: '800' }, dueArrow: { color: colors.blue, fontSize: 20 }, reviewCard: { padding: 13, borderRadius: 16, borderWidth: 1, borderColor: colors.line, backgroundColor: colors.white, gap: 9 }, reviewsLoadMore: { minHeight: 42, alignItems: 'center', justifyContent: 'center', borderRadius: 11, backgroundColor: colors.blue }, reviewsLoadMoreDisabled: { opacity: 0.65 }, reviewTop: { flexDirection: 'row', alignItems: 'center', gap: 9 }, reviewAvatar: { width: 35, height: 35, borderRadius: 12, alignItems: 'center', justifyContent: 'center', backgroundColor: '#eaf1ff' }, reviewCopy: { flex: 1 }, reviewPro: { color: colors.ink, fontSize: 11, fontWeight: '900' }, reviewService: { color: colors.muted, fontSize: 9, marginTop: 2 }, stars: { color: '#efa900', fontSize: 11 }, unfilled: { color: '#d7deea' }, comment: { color: '#53627a', fontSize: 10, lineHeight: 15 }, reviewDate: { color: colors.muted, fontSize: 8, textAlign: 'right' },
});
