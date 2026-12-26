import { useEffect, useState } from 'react';
import { ActivityIndicator, Image, Linking, Pressable, StyleSheet, View } from 'react-native';
import { LocalizedText as Text, LocalizedTextInput as TextInput } from '@/localized-text';
import { formatLocaleDate, useLanguage } from '@/language-context';
import { LanguageSelector } from '@/language-selector';
import * as DocumentPicker from 'expo-document-picker';
import * as ImagePicker from 'expo-image-picker';
import { useLocalSearchParams, useRouter } from 'expo-router';

import { AppPage, EmptyState } from '@/components/app-page';
import { FilterPill, SectionHeading } from '@/components/customer-ui';
import { LocalProUser, useAuth } from '@/features/auth/auth-context';
import { useApiData } from '@/features/shared/use-api-data';
import { usePlatformConfig } from '@/features/shared/use-platform-config';
import { ApiError, apiRequest } from '@/services/api/client';
import { colors } from '@/theme/tokens';

type Profile = { id: number; name: string; email: string; phone: string | null; profession: string; city: string; region: string; verification_status: string; photo_url: string | null; bio: string | null; years_experience: number | null; experience_summary: string | null; service_area: string | null; location_address: string | null; location_latitude: number | null; location_longitude: number | null; service_mode: 'provider_location' | 'customer_location' | 'both'; starting_price: number | null; accepting_requests: boolean; availability: { days?: string[]; start?: string | null; end?: string | null } | null; rating: number; review_count: number };
type Review = { id: number; customer: string; service: string; rating: number; comment: string | null; created_at: string };
type ReviewData = { average_rating: number; review_count: number; reviews: Review[]; current_page: number; last_page: number };
type VerificationData = { verification_status: string; documents: { id: number; document_type: string; status: string; review_notes: string | null; created_at: string | null }[] };
const week = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
const verificationDocumentTypes = [
  { value: 'ghana_card', label: 'Ghana Card' },
  { value: 'passport', label: 'Passport' },
  { value: 'drivers_license', label: 'Driver licence' },
  { value: 'business_document', label: 'Business document' },
  { value: 'professional_certificate', label: 'Professional certificate' },
  { value: 'business_registration', label: 'Business registration' },
  { value: 'tax_document', label: 'Tax document' },
  { value: 'proof_of_address', label: 'Proof of address' },
  { value: 'insurance', label: 'Insurance' },
  { value: 'work_sample', label: 'Work sample' },
  { value: 'reference', label: 'Reference' },
  { value: 'experience_history', label: 'Experience history' },
] as const;
type Section = 'profile' | 'availability' | 'reviews' | 'verification';

export default function ProviderProfileScreen() {
  const { locale } = useLanguage();
  const router = useRouter();
  const params = useLocalSearchParams<{ section?: string }>();
  const { user, token, signOut, updateUser } = useAuth();
  const { config, error: configError } = usePlatformConfig();
  const [section, setSection] = useState<Section>('profile');
  const { data, loading, error, reload } = useApiData<{ profile: Profile }>('/api/mobile/provider/profile');
  const { data: reviewData, loading: reviewsLoading, error: reviewsError, reload: reloadReviews } = useApiData<ReviewData>('/api/mobile/provider/reviews');
  const { data: verificationData, loading: verificationLoading, error: verificationError, reload: reloadVerifications } = useApiData<VerificationData>('/api/mobile/provider/verifications');
  const [reviews, setReviews] = useState<Review[]>([]);
  const [reviewPage, setReviewPage] = useState(1);
  const [loadingMoreReviews, setLoadingMoreReviews] = useState(false);
  const [moreReviewsError, setMoreReviewsError] = useState('');
  const profile = data?.profile;
  const [editing, setEditing] = useState(false);
  const [name, setName] = useState(''); const [email, setEmail] = useState(''); const [phone, setPhone] = useState(''); const [profession, setProfession] = useState(''); const [bio, setBio] = useState(''); const [years, setYears] = useState('');
  const [experience, setExperience] = useState(''); const [city, setCity] = useState('Ho'); const [area, setArea] = useState(''); const [address, setAddress] = useState('');
  const [latitude, setLatitude] = useState(''); const [longitude, setLongitude] = useState('');
  const [serviceMode, setServiceMode] = useState<Profile['service_mode']>('both'); const [price, setPrice] = useState('');
  const [accepting, setAccepting] = useState(true); const [days, setDays] = useState<string[]>([]); const [start, setStart] = useState(''); const [end, setEnd] = useState('');
  const [busy, setBusy] = useState(false); const [notice, setNotice] = useState('');
  const [uploading, setUploading] = useState(false);
  const [documentType, setDocumentType] = useState('ghana_card');

  useEffect(() => {
    if (!profile) return;
    // eslint-disable-next-line react-hooks/set-state-in-effect -- Hydrate editable provider fields after the profile request resolves.
    setName(profile.name ?? ''); setEmail(profile.email ?? ''); setPhone(profile.phone ?? ''); setProfession(profile.profession ?? ''); setBio(profile.bio ?? ''); setYears(profile.years_experience == null ? '' : String(profile.years_experience));
    setExperience(profile.experience_summary ?? ''); setCity(profile.city ?? 'Ho'); setArea(profile.service_area ?? ''); setAddress(profile.location_address ?? '');
    setLatitude(profile.location_latitude == null ? '' : String(profile.location_latitude)); setLongitude(profile.location_longitude == null ? '' : String(profile.location_longitude));
    setServiceMode(profile.service_mode ?? 'both'); setPrice(profile.starting_price == null ? '' : String(profile.starting_price));
    setAccepting(profile.accepting_requests); setDays(profile.availability?.days ?? []); setStart(profile.availability?.start ?? ''); setEnd(profile.availability?.end ?? '');
  }, [profile]);
  useEffect(() => {
    if (!config?.cities.length || config.cities.includes(city)) return;
    // eslint-disable-next-line react-hooks/set-state-in-effect -- Keep the editable provider location within configured areas.
    setCity(config.cities[0]);
  }, [config, city]);
    // eslint-disable-next-line react-hooks/set-state-in-effect -- Apply the profile tab selected by dashboard navigation.
  useEffect(() => { if (params.section === 'availability' || params.section === 'reviews' || params.section === 'verification') setSection(params.section); }, [params.section]);
  useEffect(() => {
    if (!reviewData) return;
    // eslint-disable-next-line react-hooks/set-state-in-effect -- Initialize provider reviews from the API response.
    setReviews(reviewData.reviews);
    setReviewPage(reviewData.current_page);
    setMoreReviewsError('');
  }, [reviewData]);

  const loadMoreReviews = async () => {
    if (!token || !reviewData || loadingMoreReviews || reviewPage >= reviewData.last_page) return;
    setLoadingMoreReviews(true);
    setMoreReviewsError('');
    try {
      const result = await apiRequest<ReviewData>(`/api/mobile/provider/reviews?page=${reviewPage + 1}`, {}, token);
      setReviews((current) => {
        const ids = new Set(current.map((review) => review.id));
        return [...current, ...result.reviews.filter((review) => !ids.has(review.id))];
      });
      setReviewPage(result.current_page);
    } catch (cause) {
      setMoreReviewsError(cause instanceof Error ? cause.message : 'Could not load more reviews.');
    } finally {
      setLoadingMoreReviews(false);
    }
  };

  const saveProfile = async () => {
    if (!token) return;
    if (!config || configError || !config.cities.includes(city)) { setNotice('Service area settings are unavailable. Refresh and try again.'); return; }
    const experienceYears = years.trim() ? Number(years) : null;
    const startingPrice = price.trim() ? Number(price) : null;
    if (!name.trim()) { setNotice('Add the name customers should see on your profile.'); return; }
    if (!email.trim() || !/^\S+@\S+\.\S+$/.test(email.trim())) { setNotice('Enter a valid account email address.'); return; }
    if (!profession.trim()) { setNotice('Add your professional service or trade.'); return; }
    const lat = latitude.trim() ? Number(latitude) : null;
    const lng = longitude.trim() ? Number(longitude) : null;
    if ((lat === null) !== (lng === null) || (lat !== null && (!Number.isFinite(lat) || lat < -90 || lat > 90)) || (lng !== null && (!Number.isFinite(lng) || lng < -180 || lng > 180))) { setNotice('Enter both map coordinates using valid latitude and longitude values, or leave both blank.'); return; }
    if (experienceYears !== null && (!Number.isInteger(experienceYears) || experienceYears < 0 || experienceYears > 80)) { setNotice('Enter years of experience as a whole number from 0 to 80.'); return; }
    if (startingPrice !== null && (!Number.isFinite(startingPrice) || startingPrice < 0 || startingPrice > 999999)) { setNotice('Enter a starting price from GH₵ 0 to GH₵ 999,999, or leave it blank for quotes.'); return; }
    setBusy(true); setNotice('');
    try {
      const response = await apiRequest<{ message: string; profile?: Profile; phone_verification_required?: boolean; challenge_token?: string | null; phone?: string }>('/api/mobile/provider/profile', { method: 'PATCH', body: JSON.stringify({
        name: name.trim(), email: email.trim(), profession: profession.trim(), phone: phone.trim() || null, bio: bio.trim() || null, years_experience: experienceYears,
        experience_summary: experience.trim() || null, city, service_area: area.trim() || null, location_address: address.trim() || null,
        location_latitude: lat, location_longitude: lng, service_mode: serviceMode, starting_price: startingPrice,
      }) }, token);
      if (response.phone_verification_required) {
        if (!response.challenge_token) throw new Error('Your profile was saved, but we could not start phone verification. Please try again.');
        setEditing(false);
        router.push({ pathname: '/verify-phone', params: { challengeToken: response.challenge_token, phone: response.phone ?? phone, phoneChange: '1' } });
        return;
      }
      if (response.profile) updateUser({ ...user, name: response.profile.name, email: response.profile.email, profession: response.profile.profession, phone: response.profile.phone, city: response.profile.city } as LocalProUser);
      setEditing(false); setNotice(response.message); await reload();
    } catch (cause) { setNotice(cause instanceof ApiError ? Object.values(cause.errors).flat()[0] ?? cause.message : cause instanceof Error ? cause.message : 'Could not save profile.'); }
    finally { setBusy(false); }
  };

  const saveAvailability = async () => {
    if (!token) return;
    const startTime = start.trim();
    const endTime = end.trim();
    if (!!startTime !== !!endTime) { setNotice('Enter both working-hour times, or leave both blank.'); return; }
    if (startTime || endTime) {
      const timePattern = /^(?:[01]\d|2[0-3]):[0-5]\d$/;
      if (!timePattern.test(startTime) || !timePattern.test(endTime)) { setNotice('Use 24-hour times in HH:MM format, such as 09:00 and 17:00.'); return; }
      if (startTime >= endTime) { setNotice('Your end time must be later than your start time.'); return; }
    }
    setBusy(true); setNotice('');
    try {
      const response = await apiRequest<{ message: string }>('/api/mobile/provider/availability', { method: 'PATCH', body: JSON.stringify({ accepting_requests: accepting, availability_days: days, availability_start: startTime || null, availability_end: endTime || null }) }, token);
      setNotice(response.message); await reload();
    } catch (cause) { setNotice(cause instanceof ApiError ? Object.values(cause.errors).flat()[0] ?? cause.message : cause instanceof Error ? cause.message : 'Could not save availability.'); }
    finally { setBusy(false); }
  };

  const chooseProfilePhoto = async () => {
    if (!token) return;
    const selection = await ImagePicker.launchImageLibraryAsync({ mediaTypes: ['images'], allowsEditing: true, aspect: [1, 1], quality: .85 });
    const photo = selection.canceled ? null : selection.assets[0];
    if (!photo) return;
    if (photo.fileSize != null && photo.fileSize > 2 * 1024 * 1024) { setNotice('Upload failed: choose a profile photo smaller than 2 MB.'); return; }
    setUploading(true); setNotice('');
    try {
      const body = new FormData();
      body.append('photo', { uri: photo.uri, name: photo.fileName ?? 'provider-profile.jpg', type: photo.mimeType ?? 'image/jpeg' } as unknown as Blob);
      const result = await apiRequest<{ message: string }>('/api/mobile/provider/profile/photo', { method: 'POST', body }, token);
      setNotice(result.message); await reload();
    } catch (cause) { setNotice(`Upload failed: ${readableUploadError(cause, 'Could not upload profile photo.')}`); }
    finally { setUploading(false); }
  };

  const submitVerificationDocument = async () => {
    if (!token) return;
    const selection = await DocumentPicker.getDocumentAsync({ type: ['image/jpeg', 'image/png', 'application/pdf'], copyToCacheDirectory: true, multiple: false });
    const document = selection.canceled ? null : selection.assets[0];
    if (!document) return;
    if (document.size != null && document.size > 5 * 1024 * 1024) { setNotice('Upload failed: choose a JPG, PNG or PDF smaller than 5 MB.'); return; }
    setUploading(true); setNotice('');
    try {
      const body = new FormData();
      body.append('document_type', documentType);
      body.append('document', { uri: document.uri, name: document.name, type: document.mimeType ?? 'application/octet-stream' } as unknown as Blob);
      const result = await apiRequest<{ message: string }>('/api/mobile/provider/verifications', { method: 'POST', body }, token);
      setNotice(result.message); await reloadVerifications();
    } catch (cause) { setNotice(`Upload failed: ${readableUploadError(cause, 'Could not submit verification document.')}`); }
    finally { setUploading(false); }
  };

  const logout = async () => { await signOut(); router.replace('/login'); };
  const directions = () => { const destination = profile?.location_address ? `${profile.location_address}, ${profile.city}, ${profile.region}, Ghana` : `${profile?.city}, ${profile?.region}, Ghana`; void Linking.openURL(`https://www.google.com/maps/dir/?api=1&destination=${encodeURIComponent(destination)}`); };

  return <AppPage title="Your provider profile" subtitle="Shape your public profile, manage your working hours and see customer feedback." loading={loading && !data} error={error} onRefresh={() => { void reload(); void reloadReviews(); void reloadVerifications(); }}>
    <LanguageSelector />
    <View style={styles.cover}><View style={styles.coverOrb} /><View style={styles.identity}><View style={styles.avatar}><Text style={styles.initial}>{(profile?.name ?? user?.name ?? 'P').charAt(0).toUpperCase()}</Text></View><View style={styles.identityCopy}><Text style={styles.providerName}>{profile?.name ?? user?.name}</Text><Text style={styles.profession}>{profile?.profession ?? user?.profession}  ·  {profile?.city ?? user?.city}, Volta Region</Text><View style={[styles.verification, profile?.verification_status === 'approved' ? styles.verified : styles.pending]}><Text style={styles.verificationText}>{profile?.verification_status === 'approved' ? '✓ Verified professional' : '◷ Verification pending'}</Text></View></View></View>
      <View style={styles.ratingLine}><Text style={styles.rating}>★ {Number(profile?.rating ?? 0).toFixed(1)}</Text><Text style={styles.ratingSub}>{profile?.review_count ?? 0} customer reviews</Text><Pressable onPress={directions} style={styles.mapButton}><Text style={styles.mapText}>⌖ Location</Text></Pressable></View></View>
    <View style={styles.shortcuts}>{[{ icon: '▤', label: 'Requests', route: '/requests' }, { icon: '⚒', label: 'Services', route: '/provider-services' }, { icon: 'GH₵', label: 'Earnings', route: '/earnings' }].map((item) => <Pressable key={item.label} onPress={() => router.push(item.route as '/requests' | '/provider-services' | '/earnings')} style={styles.shortcut}><Text style={styles.shortcutIcon}>{item.icon}</Text><Text style={styles.shortcutLabel}>{item.label}</Text></Pressable>)}</View>
    <View style={styles.segmentRail}><FilterPill label="Profile details" selected={section === 'profile'} onPress={() => setSection('profile')} /><FilterPill label="Availability" selected={section === 'availability'} onPress={() => setSection('availability')} /><FilterPill label="Verification" selected={section === 'verification'} onPress={() => setSection('verification')} /><FilterPill label={`Reviews (${profile?.review_count ?? 0})`} selected={section === 'reviews'} onPress={() => setSection('reviews')} /></View>
    {notice ? <Text style={[styles.notice, (notice.toLowerCase().includes('could not') || notice.toLowerCase().includes('upload failed')) && styles.noticeError]}>{notice}</Text> : null}
    {section === 'profile' ? <View style={styles.panel}><SectionHeading title={editing ? 'Edit public profile' : 'Professional details'} action={editing ? 'Cancel' : 'Edit'} onAction={() => { setEditing(!editing); setNotice(''); }} />
      {editing ? <>
        <View style={styles.photoRow}>{profile?.photo_url ? <Image source={{ uri: profile.photo_url }} style={styles.photoPreview} /> : <View style={styles.photoPlaceholder}><Text style={styles.photoPlaceholderText}>{(profile?.name ?? 'P').charAt(0)}</Text></View>}<View style={styles.photoCopy}><Text style={styles.photoTitle}>Profile photo</Text><Text style={styles.photoHint}>JPG, PNG or WebP · up to 2 MB</Text><Pressable disabled={uploading} onPress={() => void chooseProfilePhoto()} style={styles.photoButton}>{uploading ? <ActivityIndicator color={colors.blue} size="small" /> : <Text style={styles.photoButtonText}>Choose photo</Text>}</Pressable></View></View>
        <Field label="Display name" value={name} onChangeText={setName} /><Field label="Account email" value={email} onChangeText={setEmail} keyboardType="email-address" autoCapitalize="none" autoCorrect={false} /><Field label="Professional service or trade" value={profession} onChangeText={setProfession} /><Field label="Phone number" value={phone} onChangeText={setPhone} keyboardType="phone-pad" /><Field label="About your work" value={bio} onChangeText={setBio} multiline /><Field label="Years of experience" value={years} onChangeText={setYears} keyboardType="number-pad" /><Field label="Experience and training" value={experience} onChangeText={setExperience} multiline />
        <Text style={styles.fieldLabel}>Main town</Text>{configError ? <Text style={styles.errorText}>Could not load service areas: {configError}</Text> : null}<View style={styles.chips}>{(config?.cities ?? []).map((item) => <FilterPill key={item} label={item} selected={city === item} onPress={() => setCity(item)} />)}</View>
        <Field label="Communities served" value={area} onChangeText={setArea} placeholder="Ho and nearby communities" /><Field label="Business landmark or public address" value={address} onChangeText={setAddress} placeholder="Optional; only add a public location" /><Text style={styles.panelSub}>Optional public map pin coordinates. Leave both blank to hide your pin.</Text><View style={styles.timeRow}><Field label="Latitude" value={latitude} onChangeText={setLatitude} keyboardType="decimal-pad" /><Field label="Longitude" value={longitude} onChangeText={setLongitude} keyboardType="decimal-pad" /></View>
        <Text style={styles.fieldLabel}>Where you work</Text><View style={styles.chips}>{([{ key: 'both', label: 'Both locations' }, { key: 'customer_location', label: 'Travel to customers' }, { key: 'provider_location', label: 'Customers visit me' }] as const).map((item) => <FilterPill key={item.key} label={item.label} selected={serviceMode === item.key} onPress={() => setServiceMode(item.key)} />)}</View>
        <Field label="Starting price (GH₵)" value={price} onChangeText={setPrice} keyboardType="decimal-pad" />
        <Pressable onPress={() => void saveProfile()} disabled={busy} style={styles.primary}>{busy ? <ActivityIndicator color={colors.white} /> : <Text style={styles.primaryText}>Save profile</Text>}</Pressable>
      </> : <>
        <Detail label="Profession" value={profile?.profession ?? '—'} /><Detail label="Town and region" value={`${profile?.city ?? 'Ho'}, ${profile?.region ?? 'Volta Region'}`} /><Detail label="Areas served" value={profile?.service_area || 'Add the communities you serve'} /><Detail label="Experience" value={profile?.years_experience == null ? 'Not added yet' : `${profile.years_experience} years`} /><Detail label="Starting rate" value={profile?.starting_price == null ? 'Quote on request' : `GH₵ ${Number(profile.starting_price).toFixed(2)}`} /><Text style={styles.bio}>{profile?.bio || 'Add a short, friendly introduction so customers can get to know your work.'}</Text><Pressable onPress={() => setEditing(true)} style={styles.secondary}><Text style={styles.secondaryText}>Complete your profile</Text></Pressable>
      </>}
    </View> : null}
    {section === 'availability' ? <View style={styles.panel}><Text style={styles.panelTitle}>Your working schedule</Text><Text style={styles.panelSub}>Set the days and hours customers can request your services.</Text>
      <Pressable onPress={() => setAccepting(!accepting)} style={[styles.availabilityToggle, accepting && styles.availabilityOn]}><View style={[styles.toggleDot, accepting && styles.toggleDotOn]} /><View style={styles.toggleCopy}><Text style={styles.toggleTitle}>{accepting ? 'Accepting new requests' : 'Not taking new requests'}</Text><Text style={styles.toggleSub}>Your public profile reflects this setting.</Text></View><Text style={styles.switch}>{accepting ? 'ON' : 'OFF'}</Text></Pressable>
      <Text style={styles.fieldLabel}>Days available</Text><View style={styles.chips}>{week.map((day) => <FilterPill key={day} label={day.slice(0, 3)} selected={days.includes(day)} onPress={() => setDays((current) => current.includes(day) ? current.filter((item) => item !== day) : [...current, day])} />)}</View>
      <Text style={styles.fieldLabel}>Working hours (optional)</Text><View style={styles.timeRow}><Field label="Start (24 hour)" value={start} onChangeText={setStart} placeholder="09:00" /><Field label="End (24 hour)" value={end} onChangeText={setEnd} placeholder="17:00" /></View>
      <Pressable onPress={() => void saveAvailability()} disabled={busy} style={styles.primary}>{busy ? <ActivityIndicator color={colors.white} /> : <Text style={styles.primaryText}>Save availability</Text>}</Pressable>
    </View> : null}
    {section === 'verification' ? <View style={styles.panel}><Text style={styles.panelTitle}>Identity verification</Text><Text style={styles.panelSub}>Select the type of clear photo or PDF you are submitting. LocalPro admins will review it privately.</Text><View style={styles.chips}>{verificationDocumentTypes.map((item) => <FilterPill key={item.value} label={item.label} selected={documentType === item.value} onPress={() => setDocumentType(item.value)} />)}</View><View style={[styles.verification, profile?.verification_status === 'approved' ? styles.verified : styles.pending]}><Text style={styles.verificationText}>{(verificationData?.verification_status ?? profile?.verification_status ?? 'pending').replace('_', ' ').toUpperCase()}</Text></View>{verificationError ? <Text style={styles.errorText}>{verificationError}</Text> : null}{verificationLoading && !verificationData ? <ActivityIndicator color={colors.blue} /> : null}{verificationData?.documents.map((document) => <View key={document.id} style={styles.documentCard}><View style={styles.documentCopy}><Text style={styles.documentType}>{document.document_type.replaceAll('_', ' ')}</Text><Text style={styles.documentDate}>{document.created_at ? formatLocaleDate(document.created_at, locale) : ''}</Text>{document.review_notes ? <Text style={styles.documentNotes}>{document.review_notes}</Text> : null}</View><Text style={styles.documentStatus}>{document.status.replace('_', ' ')}</Text></View>)}<Pressable disabled={uploading} onPress={() => void submitVerificationDocument()} style={styles.primary}>{uploading ? <ActivityIndicator color={colors.white} /> : <Text style={styles.primaryText}>Upload verification document</Text>}</Pressable><Text style={styles.privacyHint}>JPG, PNG or PDF up to 5 MB. Documents are sent privately to LocalPro for review and are not shown on your public profile.</Text></View> : null}
    {section === 'reviews' ? <>
      <View style={styles.reviewSummary}><Text style={styles.reviewScore}>★ {Number(reviewData?.average_rating ?? profile?.rating ?? 0).toFixed(1)}</Text><Text style={styles.reviewCount}>{reviewData?.review_count ?? profile?.review_count ?? 0} published customer reviews</Text></View>
      {reviewsError ? <Text style={styles.errorText}>{reviewsError}</Text> : null}{reviewsLoading && !reviewData ? <ActivityIndicator color={colors.blue} /> : null}
      {!reviewsLoading && !reviews.length ? <EmptyState>Your published customer reviews will appear here.</EmptyState> : null}
      {reviews.map((review) => <View key={review.id} style={styles.reviewCard}><View style={styles.reviewHead}><View style={styles.reviewAvatar}><Text style={styles.reviewInitial}>{review.customer.charAt(0)}</Text></View><View style={styles.reviewCopy}><Text style={styles.reviewName}>{review.customer}</Text><Text style={styles.reviewService}>{review.service}</Text></View><Text style={styles.stars}>{'★'.repeat(review.rating)}<Text style={styles.unfilled}>{'★'.repeat(5 - review.rating)}</Text></Text></View>{review.comment ? <Text style={styles.reviewComment}>{review.comment}</Text> : null}<Text style={styles.reviewDate}>{formatLocaleDate(review.created_at, locale)}</Text></View>)}
      {moreReviewsError ? <Text style={styles.errorText}>{moreReviewsError}</Text> : null}
      {reviewData && reviewPage < reviewData.last_page ? <Pressable onPress={() => void loadMoreReviews()} disabled={loadingMoreReviews} style={[styles.reviewLoadMore, loadingMoreReviews && styles.reviewLoadMoreDisabled]}>{loadingMoreReviews ? <ActivityIndicator color={colors.white} size="small" /> : <Text style={styles.primaryText}>Load more reviews</Text>}</Pressable> : null}
    </> : null}
    <Pressable onPress={() => void logout()} style={styles.logout}><Text style={styles.logoutText}>Log out</Text></Pressable>
  </AppPage>;
}

function readableUploadError(cause: unknown, fallback: string) {
  if (cause instanceof ApiError) return Object.values(cause.errors).flat()[0] ?? cause.message;
  return cause instanceof Error ? cause.message : fallback;
}

function Field({ label, ...props }: { label: string } & React.ComponentProps<typeof TextInput>) { return <View style={styles.field}><Text style={styles.fieldLabel}>{label}</Text><TextInput {...props} placeholderTextColor={colors.muted} style={[styles.input, props.multiline && styles.multiline]} /></View>; }
function Detail({ label, value }: { label: string; value: string }) { return <View style={styles.detail}><Text style={styles.detailLabel}>{label}</Text><Text style={styles.detailValue}>{value}</Text></View>; }

const styles = StyleSheet.create({
  cover: { overflow: 'hidden', padding: 16, borderRadius: 21, backgroundColor: '#0d3a32' }, coverOrb: { position: 'absolute', right: -45, top: -72, width: 180, height: 180, borderRadius: 90, backgroundColor: '#087b67', opacity: .8 }, identity: { flexDirection: 'row', alignItems: 'center', gap: 12 }, avatar: { width: 57, height: 57, borderRadius: 20, alignItems: 'center', justifyContent: 'center', backgroundColor: '#d7fff0' }, initial: { color: '#087b67', fontSize: 23, fontWeight: '900' }, identityCopy: { flex: 1 }, providerName: { color: colors.white, fontSize: 16, fontWeight: '900' }, profession: { color: '#c2e3d8', fontSize: 10, marginTop: 3 }, verification: { alignSelf: 'flex-start', paddingHorizontal: 8, paddingVertical: 4, borderRadius: 11, marginTop: 7 }, verified: { backgroundColor: '#0a9c74' }, pending: { backgroundColor: '#80601b' }, verificationText: { color: colors.white, fontSize: 8, fontWeight: '900' }, ratingLine: { flexDirection: 'row', alignItems: 'center', gap: 8, marginTop: 15, paddingTop: 11, borderTopWidth: 1, borderTopColor: 'rgba(255,255,255,.15)' }, rating: { color: '#ffc34d', fontSize: 12, fontWeight: '900' }, ratingSub: { flex: 1, color: '#c2e3d8', fontSize: 9 }, mapButton: { borderWidth: 1, borderColor: 'rgba(255,255,255,.35)', paddingHorizontal: 9, paddingVertical: 6, borderRadius: 10 }, mapText: { color: colors.white, fontSize: 9, fontWeight: '800' },
  shortcuts: { flexDirection: 'row', gap: 8 }, shortcut: { flex: 1, alignItems: 'center', paddingVertical: 11, borderWidth: 1, borderColor: colors.line, borderRadius: 14, backgroundColor: colors.white }, shortcutIcon: { color: colors.green, fontSize: 17, fontWeight: '900' }, shortcutLabel: { color: colors.ink, fontSize: 9, fontWeight: '800', marginTop: 4 }, segmentRail: { flexDirection: 'row', flexWrap: 'wrap', gap: 6 }, notice: { color: '#157449', fontSize: 10, padding: 10, borderRadius: 10, backgroundColor: '#eaf8f1' }, noticeError: { color: '#a12b20', backgroundColor: '#fff1ef' }, panel: { gap: 12, padding: 14, borderWidth: 1, borderColor: colors.line, borderRadius: 18, backgroundColor: colors.white }, panelTitle: { color: colors.ink, fontSize: 15, fontWeight: '900' }, panelSub: { color: colors.muted, fontSize: 10, lineHeight: 15, marginTop: -7 }, detail: { flexDirection: 'row', justifyContent: 'space-between', gap: 10, paddingVertical: 8, borderBottomWidth: 1, borderBottomColor: '#eef1f5' }, detailLabel: { color: colors.muted, fontSize: 10 }, detailValue: { flexShrink: 1, textAlign: 'right', color: colors.ink, fontSize: 10, fontWeight: '800' }, bio: { color: '#53627a', fontSize: 11, lineHeight: 17 }, secondary: { alignItems: 'center', padding: 11, borderWidth: 1, borderColor: '#cfe1d9', borderRadius: 11, backgroundColor: '#f2faf6' }, secondaryText: { color: '#087b67', fontSize: 10, fontWeight: '900' },
  field: { flex: 1, gap: 5 }, fieldLabel: { color: colors.ink, fontSize: 9, fontWeight: '900' }, input: { minHeight: 41, borderWidth: 1, borderColor: colors.line, borderRadius: 10, paddingHorizontal: 10, color: colors.ink, fontSize: 11 }, multiline: { minHeight: 76, textAlignVertical: 'top', paddingVertical: 10 }, chips: { flexDirection: 'row', flexWrap: 'wrap', gap: 6 }, primary: { minHeight: 44, alignItems: 'center', justifyContent: 'center', borderRadius: 11, backgroundColor: '#087b67' }, primaryText: { color: colors.white, fontSize: 10, fontWeight: '900' }, availabilityToggle: { flexDirection: 'row', alignItems: 'center', gap: 9, padding: 11, borderRadius: 13, backgroundColor: '#f1f3f6' }, availabilityOn: { backgroundColor: '#e6f7ef' }, toggleDot: { width: 9, height: 9, borderRadius: 5, backgroundColor: '#98a2b2' }, toggleDotOn: { backgroundColor: colors.green }, toggleCopy: { flex: 1 }, toggleTitle: { color: colors.ink, fontSize: 10, fontWeight: '900' }, toggleSub: { color: colors.muted, fontSize: 8, marginTop: 3 }, switch: { color: '#087b67', fontSize: 9, fontWeight: '900' }, timeRow: { flexDirection: 'row', gap: 8 }, reviewSummary: { alignItems: 'center', gap: 5, padding: 16, borderRadius: 16, backgroundColor: '#fff5e8' }, reviewScore: { color: '#d68b00', fontSize: 24, fontWeight: '900' }, reviewCount: { color: colors.muted, fontSize: 9 }, errorText: { color: '#a12b20', fontSize: 10 }, reviewCard: { padding: 13, borderRadius: 15, borderWidth: 1, borderColor: colors.line, backgroundColor: colors.white, gap: 8 }, reviewLoadMore: { minHeight: 42, alignItems: 'center', justifyContent: 'center', borderRadius: 11, backgroundColor: '#087b67' }, reviewLoadMoreDisabled: { opacity: 0.65 }, reviewHead: { flexDirection: 'row', alignItems: 'center', gap: 8 }, reviewAvatar: { width: 33, height: 33, borderRadius: 12, backgroundColor: '#e6f7ef', alignItems: 'center', justifyContent: 'center' }, reviewInitial: { color: '#087b67', fontSize: 13, fontWeight: '900' }, reviewCopy: { flex: 1 }, reviewName: { color: colors.ink, fontSize: 10, fontWeight: '900' }, reviewService: { color: colors.muted, fontSize: 8, marginTop: 2 }, stars: { color: '#eda400', fontSize: 10 }, unfilled: { color: '#d8dee7' }, reviewComment: { color: '#526179', fontSize: 10, lineHeight: 15 }, reviewDate: { color: colors.muted, fontSize: 8, textAlign: 'right' }, logout: { alignItems: 'center', padding: 12, borderWidth: 1, borderColor: '#f1d5d1', borderRadius: 11, backgroundColor: '#fff8f7' }, logoutText: { color: '#a12b20', fontSize: 10, fontWeight: '900' },
  photoRow: { flexDirection: 'row', alignItems: 'center', gap: 11, padding: 11, borderRadius: 13, backgroundColor: '#f2f6fc' }, photoPreview: { width: 55, height: 55, borderRadius: 18 }, photoPlaceholder: { width: 55, height: 55, alignItems: 'center', justifyContent: 'center', borderRadius: 18, backgroundColor: '#dff5ec' }, photoPlaceholderText: { color: '#087b67', fontSize: 22, fontWeight: '900' }, photoCopy: { flex: 1, gap: 4 }, photoTitle: { color: colors.ink, fontSize: 10, fontWeight: '900' }, photoHint: { color: colors.muted, fontSize: 8 }, photoButton: { alignSelf: 'flex-start', minWidth: 90, alignItems: 'center', paddingHorizontal: 9, paddingVertical: 7, borderRadius: 9, backgroundColor: colors.white }, photoButtonText: { color: colors.blue, fontSize: 8, fontWeight: '900' }, documentCard: { flexDirection: 'row', alignItems: 'center', gap: 10, padding: 10, borderRadius: 11, backgroundColor: '#f6f8fb' }, documentCopy: { flex: 1 }, documentType: { color: colors.ink, fontSize: 10, fontWeight: '900', textTransform: 'capitalize' }, documentDate: { color: colors.muted, fontSize: 8, marginTop: 3 }, documentNotes: { color: '#a12b20', fontSize: 8, marginTop: 4 }, documentStatus: { color: '#89620b', fontSize: 8, fontWeight: '900', textTransform: 'capitalize' }, privacyHint: { color: colors.muted, fontSize: 8, lineHeight: 13, textAlign: 'center' },
});
