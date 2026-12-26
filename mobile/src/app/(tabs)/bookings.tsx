import { useEffect, useMemo, useState } from 'react';
import { ActivityIndicator, Linking, Pressable, ScrollView, StyleSheet, View } from 'react-native';
import { LocalizedText as Text, LocalizedTextInput as TextInput } from '@/localized-text';
import { formatLocaleDate, useLanguage } from '@/language-context';
import { useRouter } from 'expo-router';

import { AppPage, EmptyState } from '@/components/app-page';
import { FilterPill, money, SectionHeading } from '@/components/customer-ui';
import { useAuth } from '@/features/auth/auth-context';
import { useApiData } from '@/features/shared/use-api-data';
import { apiRequest } from '@/services/api/client';
import { colors } from '@/theme/tokens';

type Booking = { id: number; request_id: number; service: string; provider_name: string | null; status: string; scheduled_at: string | null; recurrence_pattern: 'none' | 'weekly' | 'monthly'; occurrence_count: number; calendar_synced: boolean; quoted_price: number | null; final_price: number | null };
type BookingPage = { bookings: Booking[]; pagination: { current_page: number; last_page: number; total: number } };
const statusColor = (status: string) => status === 'completed' ? '#168650' : status === 'cancelled' ? '#77849a' : status === 'pending' ? '#c17a00' : colors.blue;

export default function BookingsScreen() {
  const { locale } = useLanguage();
  const router = useRouter();
  const { token, connectGoogleCalendar, disconnectGoogleCalendar } = useAuth();
  const { data, loading, error, reload } = useApiData<BookingPage>('/api/mobile/customer/bookings');
  const [loadedBookings, setLoadedBookings] = useState<Booking[]>([]);
  const [page, setPage] = useState(1);
  const [loadingMore, setLoadingMore] = useState(false);
  const [moreError, setMoreError] = useState('');
  const [savingRecurrence, setSavingRecurrence] = useState<number | null>(null);
  const [savingCalendar, setSavingCalendar] = useState<number | 'connect' | 'disconnect' | null>(null);
  const [calendarConnected, setCalendarConnected] = useState(false);
  const [recurrenceCount, setRecurrenceCount] = useState<Record<number, string>>({});
  const [filter, setFilter] = useState('all');
  useEffect(() => {
    if (!data) return;
  // eslint-disable-next-line react-hooks/set-state-in-effect -- Sync fetched booking pages into the paginated list.
    setLoadedBookings(data.bookings);
    setPage(data.pagination.current_page);
    setMoreError('');
  }, [data]);
  useEffect(() => {
    if (!token) return;
    let active = true;
    void apiRequest<{ connected: boolean }>('/api/mobile/customer/calendar/status', {}, token)
      .then((result) => { if (active) setCalendarConnected(result.connected); })
      .catch(() => { if (active) setCalendarConnected(false); });
    return () => { active = false; };
  }, [token]);
  const bookings = useMemo(() => loadedBookings.filter((booking) => filter === 'all' || (filter === 'upcoming' ? ['pending', 'accepted', 'in_progress'].includes(booking.status) : ['completed', 'cancelled', 'declined'].includes(booking.status))), [loadedBookings, filter]);
  const loadMore = async () => {
    if (!token || !data || loadingMore || page >= data.pagination.last_page) return;
    setLoadingMore(true);
    setMoreError('');
    try {
      const nextPage = page + 1;
      const result = await apiRequest<BookingPage>(`/api/mobile/customer/bookings?page=${nextPage}`, {}, token);
      setLoadedBookings((current) => {
        const ids = new Set(current.map((booking) => booking.id));
        return [...current, ...result.bookings.filter((booking) => !ids.has(booking.id))];
      });
      setPage(result.pagination.current_page);
    } catch (cause) {
      setMoreError(cause instanceof Error ? cause.message : 'Could not load more bookings.');
    } finally {
      setLoadingMore(false);
    }
  };
  const setRecurrence = async (booking: Booking, pattern: Booking['recurrence_pattern']) => {
    if (!token) return;
    setSavingRecurrence(booking.id);
    try {
      await apiRequest(`/api/mobile/customer/bookings/${booking.id}/recurrence`, { method: 'PATCH', body: JSON.stringify({ recurrence_pattern: pattern, occurrence_count: Number(recurrenceCount[booking.id] ?? 4) }) }, token);
      await reload();
    } catch (cause) { setMoreError(cause instanceof Error ? cause.message : 'Could not update this booking schedule.'); }
    finally { setSavingRecurrence(null); }
  };
  const addToCalendar = (booking: Booking) => {
    if (!booking.scheduled_at) return;
    const start = new Date(booking.scheduled_at);
    const end = new Date(start.getTime() + 60 * 60 * 1000);
    const stamp = (date: Date) => date.toISOString().replace(/[-:]/g, '').replace(/\.\d{3}/, '');
    const details = `LocalPro booking #${booking.id}${booking.provider_name ? ` with ${booking.provider_name}` : ''}`;
    const query = new URLSearchParams({ action: 'TEMPLATE', text: booking.service, dates: `${stamp(start)}/${stamp(end)}`, details });
    void Linking.openURL(`https://calendar.google.com/calendar/render?${query.toString()}`);
  };
  const calendarAction = async () => {
    if (!token) return;
    setSavingCalendar('connect');
    setMoreError('');
    try {
      await connectGoogleCalendar();
      setCalendarConnected(true);
    } catch (cause) {
      setMoreError(cause instanceof Error ? cause.message : 'Could not update Google Calendar.');
    } finally {
      setSavingCalendar(null);
    }
  };
  const disconnectCalendar = async () => {
    setSavingCalendar('disconnect');
    setMoreError('');
    try {
      await disconnectGoogleCalendar();
      setCalendarConnected(false);
    } catch (cause) {
      setMoreError(cause instanceof Error ? cause.message : 'Could not disconnect Google Calendar.');
    } finally {
      setSavingCalendar(null);
    }
  };
  const syncBookingCalendar = async (booking: Booking) => {
    if (!token) return;
    setSavingCalendar(booking.id);
    setMoreError('');
    try {
      await apiRequest(booking.calendar_synced
        ? `/api/mobile/customer/bookings/${booking.id}/calendar`
        : `/api/mobile/customer/bookings/${booking.id}/calendar/sync`, {
        method: booking.calendar_synced ? 'DELETE' : 'POST',
      }, token);
      await reload();
    } catch (cause) {
      setMoreError(cause instanceof Error ? cause.message : 'Could not update this Google Calendar event.');
    } finally {
      setSavingCalendar(null);
    }
  };
  return <AppPage title="Your bookings" subtitle="A clear view of the services you have arranged with local professionals." loading={loading && !data} error={error} onRefresh={reload}>
    <View style={styles.summary}><View style={styles.summaryIcon}><Text style={styles.calendar}>▦</Text></View><View style={styles.summaryCopy}><Text style={styles.summaryTitle}>{data?.pagination.total ?? loadedBookings.length} booking records</Text><Text style={styles.summaryText}>New bookings are created automatically when you send a request.</Text></View></View>
    <SectionHeading title="Your schedule" />
    <View style={styles.calendarConnection}><View style={styles.connectionCopy}><Text style={styles.connectionTitle}>{calendarConnected ? 'Google Calendar connected' : 'Connect Google Calendar'}</Text><Text style={styles.connectionHint}>{calendarConnected ? 'Sync booking appointments and remove their events.' : 'Connect Google to sync booking appointments.'}</Text></View>{calendarConnected ? <Pressable disabled={savingCalendar === 'disconnect'} onPress={() => void disconnectCalendar()} style={[styles.connectionButton, { backgroundColor: '#fff8f7', borderWidth: 1, borderColor: '#f1d5d1' }]}>{savingCalendar === 'disconnect' ? <ActivityIndicator color="#a12b20" size="small" /> : <Text style={[styles.connectionButtonText, { color: '#a12b20' }]}>Disconnect</Text>}</Pressable> : null}<Pressable disabled={savingCalendar === 'connect'} onPress={() => void calendarAction()} style={styles.connectionButton}>{savingCalendar === 'connect' ? <ActivityIndicator color={colors.white} size="small" /> : <Text style={styles.connectionButtonText}>{calendarConnected ? 'Reconnect' : 'Connect'}</Text>}</Pressable></View>
    <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={styles.filters}><FilterPill label="All bookings" selected={filter === 'all'} onPress={() => setFilter('all')} /><FilterPill label="Upcoming" selected={filter === 'upcoming'} onPress={() => setFilter('upcoming')} /><FilterPill label="Past bookings" selected={filter === 'past'} onPress={() => setFilter('past')} /></ScrollView>
    {!loading && !bookings.length ? <EmptyState>{filter === 'all' ? 'Your booking history is ready. Send a service request to start arranging work.' : 'No bookings in this section yet.'}</EmptyState> : null}
    {bookings.map((booking) => <View key={booking.id} style={styles.card}>
      <View style={styles.top}><View style={styles.icon}><Text style={styles.iconText}>▦</Text></View><View style={styles.details}><Text style={styles.service}>{booking.service}</Text><Text style={styles.provider}>{booking.provider_name ?? 'LocalPro professional'}</Text></View><View style={styles.status}><View style={[styles.dot, { backgroundColor: statusColor(booking.status) }]} /><Text style={[styles.statusText, { color: statusColor(booking.status) }]}>{booking.status.replace('_', ' ')}</Text></View></View>
      <View style={styles.row}><Text style={styles.rowLabel}>Appointment</Text><Text style={styles.rowValue}>{booking.scheduled_at ? formatLocaleDate(booking.scheduled_at, locale, true) : 'Date to be arranged'}</Text></View>
      {booking.request_id && ['pending', 'accepted'].includes(booking.status) ? <View style={styles.recurrence}><Text style={styles.rowLabel}>Repeat schedule</Text><View style={styles.recurrenceOptions}>{(['none', 'weekly', 'monthly'] as const).map((pattern) => <Pressable key={pattern} disabled={savingRecurrence === booking.id} onPress={() => void setRecurrence(booking, pattern)} style={[styles.recurrenceChoice, booking.recurrence_pattern === pattern && styles.recurrenceSelected]}><Text style={[styles.recurrenceText, booking.recurrence_pattern === pattern && styles.recurrenceTextSelected]}>{pattern === 'none' ? 'One time' : pattern}</Text></Pressable>)}</View>{booking.recurrence_pattern !== 'none' ? <View style={styles.occurrenceRow}><Text style={styles.recurrenceHint}>Occurrences (1–52)</Text><TextInput value={recurrenceCount[booking.id] ?? String(booking.occurrence_count || 4)} onChangeText={(value) => setRecurrenceCount((current) => ({ ...current, [booking.id]: value }))} keyboardType="number-pad" style={styles.occurrenceInput} /></View> : null}{savingRecurrence === booking.id ? <ActivityIndicator color={colors.blue} size="small" /> : null}</View> : null}
      <View style={styles.bottom}><Text style={styles.price}>{money(booking.final_price ?? booking.quoted_price)}</Text><View style={styles.actions}>{booking.scheduled_at ? <Pressable disabled={savingCalendar === booking.id} onPress={() => calendarConnected ? void syncBookingCalendar(booking) : addToCalendar(booking)} style={styles.calendarButton}>{savingCalendar === booking.id ? <ActivityIndicator color={colors.green} size="small" /> : <Text style={styles.calendarText}>{calendarConnected ? (booking.calendar_synced ? 'Remove calendar event' : 'Sync to Google Calendar') : 'Add to calendar'}</Text>}</Pressable> : null}{booking.request_id ? <Pressable onPress={() => router.push({ pathname: '/messages/[requestId]', params: { requestId: String(booking.request_id) } })} style={styles.message}><Text style={styles.messageText}>Message professional</Text></Pressable> : null}</View></View>
    </View>)}
    {moreError ? <Text style={styles.moreError}>{moreError}</Text> : null}
    {data && page < data.pagination.last_page ? <Pressable onPress={() => void loadMore()} disabled={loadingMore} style={[styles.loadMore, loadingMore && styles.loadMoreDisabled]}>{loadingMore ? <ActivityIndicator color={colors.white} size="small" /> : <Text style={styles.loadMoreText}>Load more bookings</Text>}</Pressable> : null}
    <Text style={styles.footnote}>Your displayed status and quote are loaded from the booking record connected to your service request.</Text>
  </AppPage>;
}

const styles = StyleSheet.create({
  summary: { flexDirection: 'row', gap: 11, padding: 15, alignItems: 'center', borderRadius: 17, backgroundColor: '#eaf1ff' }, summaryIcon: { width: 39, height: 39, borderRadius: 13, alignItems: 'center', justifyContent: 'center', backgroundColor: colors.white }, calendar: { color: colors.blue, fontSize: 21, fontWeight: '900' }, summaryCopy: { flex: 1 }, summaryTitle: { color: colors.ink, fontSize: 12, fontWeight: '900' }, summaryText: { color: colors.muted, fontSize: 10, lineHeight: 15, marginTop: 3 }, calendarConnection: { flexDirection: 'row', alignItems: 'center', gap: 10, padding: 12, borderRadius: 14, backgroundColor: '#eff8f3' }, connectionCopy: { flex: 1 }, connectionTitle: { color: colors.ink, fontSize: 10, fontWeight: '900' }, connectionHint: { color: colors.muted, fontSize: 9, lineHeight: 13, marginTop: 3 }, connectionButton: { minWidth: 72, minHeight: 34, paddingHorizontal: 10, alignItems: 'center', justifyContent: 'center', borderRadius: 9, backgroundColor: colors.green }, connectionButtonText: { color: colors.white, fontSize: 9, fontWeight: '900' }, filters: { gap: 7, paddingRight: 12 }, recurrence: { gap: 8, paddingVertical: 9, borderTopWidth: 1, borderTopColor: '#edf0f5' }, recurrenceOptions: { flexDirection: 'row', gap: 6 }, recurrenceChoice: { paddingHorizontal: 9, paddingVertical: 7, borderRadius: 10, backgroundColor: '#f1f3f6' }, recurrenceSelected: { backgroundColor: '#e5edff' }, recurrenceText: { color: colors.muted, fontSize: 9, textTransform: 'capitalize' }, recurrenceTextSelected: { color: colors.blue, fontWeight: '900' }, recurrenceHint: { color: colors.muted, fontSize: 8 },
  card: { padding: 14, gap: 13, borderWidth: 1, borderColor: colors.line, borderRadius: 18, backgroundColor: colors.white }, loadMore: { minHeight: 42, alignItems: 'center', justifyContent: 'center', borderRadius: 11, backgroundColor: colors.blue }, loadMoreDisabled: { opacity: 0.65 }, loadMoreText: { color: colors.white, fontSize: 10, fontWeight: '900' }, moreError: { color: '#a12b20', fontSize: 10, textAlign: 'center' }, top: { flexDirection: 'row', alignItems: 'center', gap: 9 }, icon: { width: 37, height: 37, borderRadius: 13, alignItems: 'center', justifyContent: 'center', backgroundColor: '#fff1dc' }, iconText: { color: colors.orange, fontSize: 17 }, details: { flex: 1 }, service: { color: colors.ink, fontSize: 12, fontWeight: '900' }, provider: { color: colors.muted, fontSize: 10, marginTop: 3 }, status: { alignItems: 'center', flexDirection: 'row', gap: 5 }, dot: { width: 7, height: 7, borderRadius: 4 }, statusText: { textTransform: 'capitalize', fontSize: 9, fontWeight: '900' }, row: { flexDirection: 'row', justifyContent: 'space-between', gap: 7, paddingVertical: 9, borderTopWidth: 1, borderTopColor: '#edf0f5' }, rowLabel: { color: colors.muted, fontSize: 10 }, rowValue: { color: colors.ink, fontSize: 10, fontWeight: '700', textAlign: 'right', flexShrink: 1 }, occurrenceRow: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between' }, occurrenceInput: { width: 75, height: 35, borderWidth: 1, borderColor: colors.line, borderRadius: 9, paddingHorizontal: 9, color: colors.ink, fontSize: 10 }, bottom: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', gap: 8 }, actions: { flexDirection: 'row', flexWrap: 'wrap', justifyContent: 'flex-end', gap: 6 }, calendarButton: { paddingHorizontal: 10, paddingVertical: 9, borderRadius: 10, backgroundColor: '#e6f7ef' }, calendarText: { color: colors.green, fontSize: 9, fontWeight: '900' }, price: { color: colors.ink, fontSize: 12, fontWeight: '900' }, message: { paddingHorizontal: 12, paddingVertical: 9, borderRadius: 10, backgroundColor: colors.blue }, messageText: { color: colors.white, fontSize: 9, fontWeight: '900' }, footnote: { color: colors.muted, fontSize: 9, lineHeight: 14, textAlign: 'center', paddingHorizontal: 14 },
});
