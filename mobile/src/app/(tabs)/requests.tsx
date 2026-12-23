import { useCallback, useEffect, useMemo, useState } from 'react';
import { ActivityIndicator, Alert, Linking, Modal, Pressable, ScrollView, StyleSheet, View } from 'react-native';
import { LocalizedText as Text, LocalizedTextInput as TextInput } from '@/localized-text';
import { useLocalSearchParams, useRouter } from 'expo-router';

import { AppPage, EmptyState } from '@/components/app-page';
import { FilterPill, money, SectionHeading } from '@/components/customer-ui';
import { useAuth } from '@/features/auth/auth-context';
import { formatLocaleDate, useLanguage } from '@/language-context';
import { useApiData } from '@/features/shared/use-api-data';
import { ApiError, apiRequest } from '@/services/api/client';
import { colors } from '@/theme/tokens';

type RequestItem = { id: number; service: string; description: string; city: string; address?: string | null; preferred_at?: string | null; scheduled_at?: string | null; status: string; customer_name?: string; provider_name?: string | null; quoted_price?: number | null; final_price?: number | null; created_at: string; has_review?: boolean; has_paid?: boolean };
type RequestsResult = { requests: RequestItem[]; pagination: { current_page: number; last_page: number; total: number }; verification_status?: string | null };
const filters = [{ value: 'all', label: 'All' }, { value: 'pending', label: 'Waiting' }, { value: 'accepted', label: 'Accepted' }, { value: 'in_progress', label: 'In progress' }, { value: 'completed', label: 'Completed' }, { value: 'cancelled', label: 'Closed' }];

export default function RequestsScreen() {
  const router = useRouter();
  const params = useLocalSearchParams<{ filter?: string }>();
  const { user, token } = useAuth();
  const { t, locale } = useLanguage();
  const provider = user?.role === 'provider';
  const requestPath = provider ? '/api/mobile/provider/requests' : '/api/mobile/customer/requests';
  const { data, loading, error, reload } = useApiData<RequestsResult>(requestPath);
  const [loadedRequests, setLoadedRequests] = useState<RequestItem[]>([]);
  const [page, setPage] = useState(1);
  const [loadingMore, setLoadingMore] = useState(false);
  const [moreError, setMoreError] = useState('');
  const [filter, setFilter] = useState(params.filter ?? 'all');
  const [actionError, setActionError] = useState('');
  const [busyId, setBusyId] = useState<number | null>(null);
  const [reviewTarget, setReviewTarget] = useState<RequestItem | null>(null);
  const [rating, setRating] = useState(5);
  const [comment, setComment] = useState('');
  const [reviewBusy, setReviewBusy] = useState(false);
  const [providerTarget, setProviderTarget] = useState<RequestItem | null>(null);
  const [quote, setQuote] = useState('');
  const [appointmentDate, setAppointmentDate] = useState('');
  const [providerSaveBusy, setProviderSaveBusy] = useState(false);
  const [paymentBusyId, setPaymentBusyId] = useState<number | null>(null);
  useEffect(() => {
    if (!data) return;
  // eslint-disable-next-line react-hooks/set-state-in-effect -- Sync fetched request pages into the paginated list.
    setLoadedRequests(data.requests);
    setPage(data.pagination.current_page);
    setMoreError('');
  }, [data]);
  const verificationStatus = data?.verification_status ?? user?.verification_status;
  const items = useMemo(() => loadedRequests.filter((item) => filter === 'all' || (filter === 'cancelled' ? ['cancelled', 'declined'].includes(item.status) : item.status === filter)), [loadedRequests, filter]);
  // eslint-disable-next-line react-hooks/set-state-in-effect -- Apply the request filter passed by dashboard navigation.
  useEffect(() => { if (params.filter) setFilter(params.filter); }, [params.filter]);

  const loadMore = async () => {
    if (!token || !data || loadingMore || page >= data.pagination.last_page) return;
    setLoadingMore(true);
    setMoreError('');
    try {
      const result = await apiRequest<RequestsResult>(`${requestPath}?page=${page + 1}`, {}, token);
      setLoadedRequests((current) => {
        const ids = new Set(current.map((item) => item.id));
        return [...current, ...result.requests.filter((item) => !ids.has(item.id))];
      });
      setPage(result.pagination.current_page);
    } catch (cause) {
      setMoreError(cause instanceof Error ? cause.message : 'Could not load more requests.');
    } finally {
      setLoadingMore(false);
    }
  };

  const update = useCallback(async (item: RequestItem, status: 'accepted' | 'declined' | 'completed' | 'cancel', extras: { quoted_price?: number; scheduled_at?: string } = {}) => {
    if (!token) return false;
    setBusyId(item.id); setActionError('');
    try {
      if (status === 'cancel') await apiRequest(`/api/mobile/customer/requests/${item.id}/cancel`, { method: 'PATCH' }, token);
      else await apiRequest(`/api/mobile/provider/requests/${item.id}`, { method: 'PATCH', body: JSON.stringify({ status, ...extras }) }, token);
      await reload();
      return true;
    } catch (cause) { setActionError(cause instanceof ApiError ? cause.message : 'Could not update this request.'); return false; }
    finally { setBusyId(null); }
  }, [reload, token]);

  const confirmStatusChange = (item: RequestItem, status: 'declined' | 'completed' | 'cancel') => {
    const copy = status === 'cancel'
      ? { title: 'Cancel this request?', body: 'The professional will be notified, and this request cannot be reopened.', action: 'Cancel request' }
      : status === 'declined'
        ? { title: 'Decline this job?', body: 'The customer will be notified that you cannot take this request.', action: 'Decline request' }
        : { title: 'Mark this job complete?', body: 'This tells the customer the work is finished and allows them to review and pay.', action: 'Mark complete' };
    Alert.alert(t(copy.title), t(copy.body), [
      { text: t('Go back'), style: 'cancel' },
      { text: t(copy.action), style: status === 'completed' ? 'default' : 'destructive', onPress: () => { void update(item, status); } },
    ]);
  };

  const openProviderReply = (item: RequestItem) => { setQuote(item.quoted_price == null ? '' : String(item.quoted_price)); setAppointmentDate(''); setProviderTarget(item); };
  const saveProviderReply = async () => {
    if (!providerTarget) return;
    if (!quote.trim() && !appointmentDate.trim() && providerTarget.status === 'accepted') { setActionError('Add a quote or appointment date before updating.'); return; }
    if (quote.trim() && (!Number.isFinite(Number(quote)) || Number(quote) < 0)) { setActionError('Enter a valid quote of zero or more Ghana cedis.'); return; }
    if (appointmentDate.trim()) {
      const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(appointmentDate.trim());
      const scheduledDate = match ? new Date(Date.UTC(Number(match[1]), Number(match[2]) - 1, Number(match[3]))) : null;
      const isRealDate = !!match && !!scheduledDate
        && scheduledDate.getUTCFullYear() === Number(match[1])
        && scheduledDate.getUTCMonth() === Number(match[2]) - 1
        && scheduledDate.getUTCDate() === Number(match[3]);
      const today = new Date();
      today.setHours(0, 0, 0, 0);
      if (!isRealDate) { setActionError('Enter the appointment date as YYYY-MM-DD, for example 2026-12-31.'); return; }
      if (scheduledDate && scheduledDate < new Date(Date.UTC(today.getFullYear(), today.getMonth(), today.getDate()))) { setActionError('Choose today or a future date for the appointment.'); return; }
    }
    setProviderSaveBusy(true); setActionError('');
    try {
      const extras: { quoted_price?: number; scheduled_at?: string } = {};
      if (quote.trim()) extras.quoted_price = Number(quote);
      if (appointmentDate.trim()) extras.scheduled_at = appointmentDate.trim();
      if (await update(providerTarget, 'accepted', extras)) setProviderTarget(null);
    } finally { setProviderSaveBusy(false); }
  };

  const submitReview = async () => {
    if (!token || !reviewTarget) return;
    setReviewBusy(true); setActionError('');
    try {
      await apiRequest(`/api/mobile/customer/requests/${reviewTarget.id}/review`, { method: 'POST', body: JSON.stringify({ rating, comment: comment.trim() || null }) }, token);
      setReviewTarget(null); setComment(''); await reload(); setActionError('Your review was saved. Thank you!');
    } catch (cause) { setActionError(cause instanceof ApiError ? cause.message : 'Could not submit your review.'); }
    finally { setReviewBusy(false); }
  };

  const startPayment = async (item: RequestItem) => {
    if (!token) return;
    setPaymentBusyId(item.id); setActionError('');
    try {
      const result = await apiRequest<{ checkout_url: string }>(`/api/mobile/customer/requests/${item.id}/pay`, { method: 'POST' }, token);
      await Linking.openURL(result.checkout_url);
    } catch (cause) {
      setActionError(cause instanceof ApiError ? cause.message : cause instanceof Error ? cause.message : 'Could not open secure checkout.');
    } finally { setPaymentBusyId(null); }
  };

  return <>
    <AppPage title={provider ? 'Customer requests' : 'Your service requests'} subtitle="Every job, update and conversation in one place." loading={loading && !data} error={error} onRefresh={reload}>
      {!provider ? <View style={styles.tip}><Text style={styles.tipIcon}>✓</Text><Text style={styles.tipText}>Keep all arrangements and updates in LocalPro so your service history stays together.</Text></View> : null}
      <SectionHeading title="Request status" />
      <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={styles.filterRail}>{filters.map((item) => <FilterPill key={item.value} label={item.label} selected={filter === item.value} onPress={() => setFilter(item.value)} />)}</ScrollView>
      {provider && verificationStatus !== 'approved' ? <Pressable onPress={() => router.push('/profile?section=verification')} style={styles.verificationNotice}><Text style={styles.verificationIcon}>✓</Text><View style={styles.verificationCopy}><Text style={styles.verificationTitle}>Complete provider verification</Text><Text style={styles.verificationText}>Your profile must be approved before you can accept new customer requests.</Text></View><Text style={styles.verificationArrow}>›</Text></Pressable> : null}
      {actionError ? <Text style={[styles.feedback, actionError.includes('saved') && styles.success]}>{actionError}</Text> : null}
      {!loading && !items.length ? <EmptyState>{filter === 'all' ? (provider ? 'No customer requests yet. New jobs will appear here.' : 'No requests in your history yet. Find a professional when you need a hand.') : `There are no ${filter.replace('_', ' ')} requests here.`}</EmptyState> : null}
      {items.map((item) => <View key={item.id} style={styles.requestCard}>
        <View style={styles.cardTop}><View style={styles.serviceIcon}><Text style={styles.serviceGlyph}>⌁</Text></View><View style={styles.cardHeading}><Text style={styles.serviceName}>{item.service}</Text><Text style={styles.person}>{provider ? item.customer_name : item.provider_name ?? 'Waiting for a professional'}</Text></View><View style={[styles.status, item.status === 'completed' ? styles.statusGreen : item.status === 'pending' ? styles.statusAmber : item.status === 'cancelled' || item.status === 'declined' ? styles.statusGray : styles.statusBlue]}><Text style={styles.statusText}>{item.status.replace('_', ' ')}</Text></View></View>
        <Text style={styles.description} numberOfLines={3}>{item.description}</Text>
        <View style={styles.meta}><Text style={styles.metaText}>⌖  {item.city}, Volta Region</Text><Text style={styles.metaText}>{formatLocaleDate(item.created_at, locale)}</Text></View>
        {item.address ? <Text style={styles.detailLine}>Landmark / address: {item.address}</Text> : null}
        {item.scheduled_at || item.preferred_at ? <Text style={styles.detailLine}>{item.scheduled_at ? 'Confirmed appointment' : 'Preferred time'}: {formatLocaleDate(item.scheduled_at ?? item.preferred_at ?? '', locale, true)}</Text> : null}
        <View style={styles.footer}><Text style={styles.price}>{money(item.final_price ?? item.quoted_price)}</Text><Pressable onPress={() => router.push({ pathname: '/messages/[requestId]', params: { requestId: String(item.id) } })} style={styles.secondary}><Text style={styles.secondaryText}>Message</Text></Pressable>
          {provider && item.status === 'pending' ? <><Pressable disabled={busyId === item.id} onPress={() => confirmStatusChange(item, 'declined')} style={styles.secondary}><Text style={styles.secondaryText}>{busyId === item.id ? '…' : 'Decline'}</Text></Pressable><Pressable disabled={busyId === item.id || verificationStatus !== 'approved'} onPress={() => openProviderReply(item)} style={[styles.primary, verificationStatus !== 'approved' && styles.disabledAction]}><Text style={styles.primaryText}>{verificationStatus === 'approved' ? 'Accept' : 'Verify first'}</Text></Pressable></> : null}
          {provider && item.status === 'accepted' ? <><Pressable onPress={() => openProviderReply(item)} style={styles.secondary}><Text style={styles.secondaryText}>Quote / date</Text></Pressable><Pressable disabled={busyId === item.id} onPress={() => confirmStatusChange(item, 'completed')} style={styles.primary}><Text style={styles.primaryText}>{busyId === item.id ? '…' : 'Complete'}</Text></Pressable></> : null}
          {!provider && ['pending', 'accepted'].includes(item.status) ? <Pressable disabled={busyId === item.id} onPress={() => confirmStatusChange(item, 'cancel')} style={styles.cancel}><Text style={styles.cancelText}>{busyId === item.id ? '…' : 'Cancel'}</Text></Pressable> : null}
          {!provider && item.status === 'completed' && !item.has_paid && (item.final_price ?? 0) > 0 ? <Pressable disabled={paymentBusyId === item.id} onPress={() => void startPayment(item)} style={styles.primary}><Text style={styles.primaryText}>{paymentBusyId === item.id ? 'Opening…' : 'Pay securely'}</Text></Pressable> : null}
          {!provider && item.status === 'completed' && !item.has_review ? <Pressable onPress={() => { setRating(5); setComment(''); setReviewTarget(item); }} style={styles.primary}><Text style={styles.primaryText}>Review</Text></Pressable> : null}
        </View>
      </View>)}
      {moreError ? <Text style={styles.moreError}>{moreError}</Text> : null}
      {data && page < data.pagination.last_page ? <Pressable onPress={() => void loadMore()} disabled={loadingMore} style={[styles.loadMore, loadingMore && styles.loadMoreDisabled]}>{loadingMore ? <ActivityIndicator color={colors.white} size="small" /> : <Text style={styles.loadMoreText}>Load more requests</Text>}</Pressable> : null}
    </AppPage>
    <Modal visible={!!providerTarget} transparent animationType="slide" onRequestClose={() => setProviderTarget(null)}><View style={styles.modalShade}><View style={styles.modalCard}><View style={styles.modalTop}><View><Text style={styles.modalEyebrow}>{providerTarget?.status === 'pending' ? 'RESPOND TO REQUEST' : 'UPDATE YOUR ARRANGEMENT'}</Text><Text style={styles.modalTitle}>{providerTarget?.service}</Text></View><Pressable onPress={() => setProviderTarget(null)}><Text style={styles.close}>×</Text></Pressable></View><Text style={styles.modalHint}>Send an optional price and appointment date to the customer. You can discuss final details in Messages.</Text><Text style={styles.modalLabel}>Your quote (GH₵)</Text><TextInput value={quote} onChangeText={setQuote} keyboardType="decimal-pad" placeholder="e.g. 150.00" placeholderTextColor={colors.muted} style={styles.modalInput} /><Text style={styles.modalLabel}>Appointment date (YYYY-MM-DD)</Text><TextInput value={appointmentDate} onChangeText={setAppointmentDate} placeholder="Optional" placeholderTextColor={colors.muted} style={styles.modalInput} />{actionError ? <Text style={styles.actionError}>{actionError}</Text> : null}<Pressable disabled={providerSaveBusy} onPress={() => void saveProviderReply()} style={styles.submitReview}>{providerSaveBusy ? <ActivityIndicator color={colors.white} /> : <Text style={styles.primaryText}>{providerTarget?.status === 'pending' ? 'Accept request' : 'Save arrangement'}</Text>}</Pressable></View></View></Modal>
    <Modal visible={!!reviewTarget} transparent animationType="slide" onRequestClose={() => setReviewTarget(null)}>
      <View style={styles.modalShade}><View style={styles.modalCard}><View style={styles.modalTop}><View><Text style={styles.modalEyebrow}>YOUR EXPERIENCE MATTERS</Text><Text style={styles.modalTitle}>Rate {reviewTarget?.provider_name ?? 'your professional'}</Text></View><Pressable onPress={() => setReviewTarget(null)}><Text style={styles.close}>×</Text></Pressable></View>
        <View style={styles.stars}>{[1, 2, 3, 4, 5].map((star) => <Pressable key={star} onPress={() => setRating(star)} hitSlop={8}><Text style={[styles.star, star <= rating && styles.starSelected]}>★</Text></Pressable>)}</View>
        <Text style={styles.modalHint}>How did the {reviewTarget?.service.toLowerCase()} go?</Text><TextInput value={comment} onChangeText={setComment} placeholder="Share a helpful detail (optional)" placeholderTextColor={colors.muted} multiline maxLength={2000} style={styles.comment} />
        <Pressable onPress={() => void submitReview()} disabled={reviewBusy} style={styles.submitReview}>{reviewBusy ? <ActivityIndicator color={colors.white} /> : <Text style={styles.primaryText}>Publish review</Text>}</Pressable>
      </View></View>
    </Modal>
  </>;
}

const styles = StyleSheet.create({
  tip: { flexDirection: 'row', alignItems: 'center', gap: 9, padding: 12, borderRadius: 14, backgroundColor: '#e9f8ef' }, tipIcon: { color: colors.white, backgroundColor: colors.green, width: 23, height: 23, textAlign: 'center', textAlignVertical: 'center', borderRadius: 12, overflow: 'hidden', fontWeight: '900' }, tipText: { flex: 1, color: '#347250', fontSize: 10, lineHeight: 15 }, filterRail: { gap: 7, paddingRight: 12 }, feedback: { color: '#a12b20', fontSize: 11, padding: 10, backgroundColor: '#fff1ef', borderRadius: 10 }, success: { color: '#17744a', backgroundColor: '#eaf8f1' },
  requestCard: { padding: 13, borderWidth: 1, borderColor: colors.line, borderRadius: 18, backgroundColor: colors.white, gap: 10 }, verificationNotice: { flexDirection: 'row', alignItems: 'center', gap: 10, padding: 12, borderRadius: 14, borderWidth: 1, borderColor: '#f0dfba', backgroundColor: '#fff8e9' }, verificationIcon: { width: 27, height: 27, textAlign: 'center', textAlignVertical: 'center', borderRadius: 14, overflow: 'hidden', color: colors.white, backgroundColor: '#ba830d', fontWeight: '900' }, verificationCopy: { flex: 1 }, verificationTitle: { color: '#76530a', fontSize: 10, fontWeight: '900' }, verificationText: { color: '#826e43', fontSize: 9, lineHeight: 14, marginTop: 3 }, verificationArrow: { color: '#997112', fontSize: 20 }, disabledAction: { opacity: 0.55 }, loadMore: { minHeight: 42, alignItems: 'center', justifyContent: 'center', borderRadius: 11, backgroundColor: colors.blue }, loadMoreDisabled: { opacity: 0.65 }, loadMoreText: { color: colors.white, fontSize: 10, fontWeight: '900' }, moreError: { color: '#a12b20', fontSize: 10, textAlign: 'center' }, cardTop: { flexDirection: 'row', alignItems: 'center', gap: 9 }, serviceIcon: { width: 36, height: 36, borderRadius: 12, backgroundColor: '#fff1dc', alignItems: 'center', justifyContent: 'center' }, serviceGlyph: { color: colors.orange, fontSize: 19 }, cardHeading: { flex: 1 }, serviceName: { color: colors.ink, fontSize: 12, fontWeight: '900' }, person: { color: colors.muted, fontSize: 10, marginTop: 3 }, status: { paddingHorizontal: 8, paddingVertical: 5, borderRadius: 15 }, statusGreen: { backgroundColor: '#e4f7ed' }, statusAmber: { backgroundColor: '#fff2d9' }, statusGray: { backgroundColor: '#eef1f5' }, statusBlue: { backgroundColor: '#e8f0ff' }, statusText: { color: colors.ink, fontSize: 8, fontWeight: '900', textTransform: 'capitalize' }, description: { color: '#5e6e87', fontSize: 10, lineHeight: 15 }, meta: { flexDirection: 'row', justifyContent: 'space-between' }, metaText: { color: colors.muted, fontSize: 9 }, footer: { flexDirection: 'row', alignItems: 'center', gap: 6, flexWrap: 'wrap', paddingTop: 9, borderTopWidth: 1, borderTopColor: '#edf0f5' }, price: { flex: 1, minWidth: 95, color: colors.ink, fontSize: 10, fontWeight: '900' }, secondary: { paddingHorizontal: 9, paddingVertical: 8, borderWidth: 1, borderColor: colors.line, borderRadius: 9 }, secondaryText: { color: colors.blueDark, fontSize: 9, fontWeight: '900' }, primary: { paddingHorizontal: 11, paddingVertical: 8, borderRadius: 9, backgroundColor: colors.blue }, primaryText: { color: colors.white, fontSize: 9, fontWeight: '900' }, cancel: { paddingHorizontal: 9, paddingVertical: 8, borderRadius: 9, backgroundColor: '#fff1ef' }, cancelText: { color: '#a12b20', fontSize: 9, fontWeight: '900' },
  detailLine: { color: '#52627a', fontSize: 9, lineHeight: 14 }, modalShade: { flex: 1, justifyContent: 'flex-end', backgroundColor: 'rgba(13,26,54,.45)' }, modalCard: { padding: 22, paddingBottom: 35, borderTopLeftRadius: 25, borderTopRightRadius: 25, backgroundColor: colors.white, gap: 12 }, modalTop: { flexDirection: 'row', justifyContent: 'space-between' }, modalEyebrow: { color: colors.blue, fontSize: 8, letterSpacing: 1.2, fontWeight: '900' }, modalTitle: { color: colors.ink, fontSize: 19, fontWeight: '900', marginTop: 4 }, close: { color: colors.muted, fontSize: 28 }, stars: { flexDirection: 'row', gap: 8, alignSelf: 'center', paddingVertical: 5 }, star: { color: '#d5dce8', fontSize: 34 }, starSelected: { color: '#f3a51e' }, modalHint: { color: colors.muted, fontSize: 10, lineHeight: 15 }, modalLabel: { color: colors.ink, fontSize: 10, fontWeight: '900', marginBottom: -7 }, modalInput: { minHeight: 43, borderWidth: 1, borderColor: colors.line, borderRadius: 11, paddingHorizontal: 11, color: colors.ink, fontSize: 12 }, actionError: { color: '#a12b20', fontSize: 10 }, comment: { minHeight: 88, textAlignVertical: 'top', borderWidth: 1, borderColor: colors.line, borderRadius: 13, padding: 12, color: colors.ink, fontSize: 12 }, submitReview: { minHeight: 47, alignItems: 'center', justifyContent: 'center', borderRadius: 12, backgroundColor: colors.blue },
});
