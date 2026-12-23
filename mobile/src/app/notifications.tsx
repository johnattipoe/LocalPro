import { useEffect, useState } from 'react';
import { ActivityIndicator, Pressable, StyleSheet, View } from 'react-native';
import { LocalizedText as Text } from '@/localized-text';
import { formatLocaleDate, useLanguage } from '@/language-context';
import { useRouter } from 'expo-router';
import { useAuth } from '@/features/auth/auth-context';
import { AppPage, EmptyState } from '@/components/app-page';
import { SectionHeading } from '@/components/customer-ui';
import { useApiData } from '@/features/shared/use-api-data';
import { API_BASE_URL, apiRequest } from '@/services/api/client';
import { colors } from '@/theme/tokens';

type Notice = { id: number; title: string; body: string | null; data?: { path?: string }; read_at: string | null; created_at: string | null };
type Result = { unread_count: number; notifications: Notice[]; next_page_url: string | null };

export default function NotificationsScreen() {
  const { locale } = useLanguage();
  const router = useRouter();
  const { token } = useAuth();
  const { data, loading, error, reload } = useApiData<Result>('/api/mobile/notifications');
  const [notifications, setNotifications] = useState<Notice[]>([]);
  const [nextPage, setNextPage] = useState<string | null>(null);
  const [loadingMore, setLoadingMore] = useState(false);
  const [moreError, setMoreError] = useState('');
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState('');
  const [messageError, setMessageError] = useState(false);
  useEffect(() => {
    if (!data) return;
  // eslint-disable-next-line react-hooks/set-state-in-effect -- Sync the latest notification page into local pagination state.
    setNotifications((current) => {
      const firstPageIds = new Set(data.notifications.map((item) => item.id));
      return [...data.notifications, ...current.filter((item) => !firstPageIds.has(item.id))];
    });
    setNextPage(data.next_page_url);
    setMoreError('');
  }, [data]);

  const markRead = async (id?: number) => {
    if (!token) return false;
    setBusy(true); setMessage(''); setMessageError(false);
    try {
      await apiRequest(id ? `/api/mobile/notifications/${id}/read` : '/api/mobile/notifications/read-all', { method: id ? 'PATCH' : 'POST' }, token);
      if (id) {
        const readAt = new Date().toISOString();
        setNotifications((items) => items.map((item) => item.id === id ? { ...item, read_at: item.read_at ?? readAt } : item));
      } else {
        const readAt = new Date().toISOString();
        setNotifications((items) => items.map((item) => ({ ...item, read_at: item.read_at ?? readAt })));
      }
      await reload();
      setMessage(id ? 'Notification marked as read.' : 'All notifications marked as read.');
      return true;
    } catch (cause) { setMessage(cause instanceof Error ? cause.message : 'Could not update notifications.'); setMessageError(true); return false; }
    finally { setBusy(false); }
  };

  const loadMore = async () => {
    if (!token || !nextPage || loadingMore) return;
    setLoadingMore(true);
    setMoreError('');
    try {
      const pageNumber = new URL(nextPage, API_BASE_URL).searchParams.get('page');
      if (!pageNumber) throw new Error('Could not find the next notification page.');
      const result = await apiRequest<Result>(`/api/mobile/notifications?page=${encodeURIComponent(pageNumber)}`, {}, token);
      setNotifications((current) => {
        const ids = new Set(current.map((item) => item.id));
        return [...current, ...result.notifications.filter((item) => !ids.has(item.id))];
      });
      setNextPage(result.next_page_url);
    } catch (cause) {
      setMoreError(cause instanceof Error ? cause.message : 'Could not load more notifications.');
    } finally {
      setLoadingMore(false);
    }
  };

  const openNotification = async (item: Notice) => {
    if (!item.read_at && !(await markRead(item.id))) return;
    const path = item.data?.path;
    if (path === '/requests' || path === '/bookings' || path === '/payments' || path === '/messages' || path === '/notifications' || path === '/earnings' || (typeof path === 'string' && (/^\/messages\/\d+$/.test(path) || /^\/profile(?:\?section=(?:verification|availability|reviews))?$/.test(path)))) {
      router.push(path as never);
    }
  };

  return <AppPage title="Notifications" subtitle="Updates about your LocalPro account and work." loading={loading && !data} error={error} onRefresh={reload}>
    <View style={styles.summary}><View style={styles.badge}><Text style={styles.badgeText}>{data?.unread_count ?? 0}</Text></View><View style={styles.summaryCopy}><Text style={styles.summaryTitle}>Unread updates</Text><Text style={styles.summaryNote}>Important messages from your LocalPro activity.</Text></View><Pressable disabled={busy || !data?.unread_count} onPress={() => void markRead()} style={[styles.readAll, (!data?.unread_count || busy) && styles.disabled]}>{busy ? <ActivityIndicator size="small" color={colors.blue} /> : <Text style={styles.readAllText}>Read all</Text>}</Pressable></View>
    {message ? <Text style={[styles.feedback, messageError && styles.feedbackError]}>{message}</Text> : null}
    <SectionHeading title="Recent activity" />
    {!loading && !notifications.length ? <EmptyState>You’re all caught up. New request, booking, and account updates will appear here.</EmptyState> : null}
    {notifications.map((item) => <Pressable key={item.id} disabled={busy} onPress={() => void openNotification(item)} style={[styles.card, !item.read_at && styles.unread]}>
      <View style={[styles.dot, !item.read_at && styles.dotUnread]} /><View style={styles.copy}><View style={styles.row}><Text style={styles.title}>{item.title}</Text><Text style={styles.date}>{item.created_at ? formatLocaleDate(item.created_at, locale) : ''}</Text></View><Text style={styles.body}>{item.body}</Text>{!item.read_at ? <Text style={styles.tap}>Tap to mark as read</Text> : null}</View>
    </Pressable>)}
    {moreError ? <Text style={styles.moreError}>{moreError}</Text> : null}
    {nextPage ? <Pressable onPress={() => void loadMore()} disabled={loadingMore} style={[styles.loadMore, loadingMore && styles.disabled]}>{loadingMore ? <ActivityIndicator size="small" color={colors.white} /> : <Text style={styles.loadMoreText}>Load more notifications</Text>}</Pressable> : null}
  </AppPage>;
}

const styles = StyleSheet.create({
  summary: { flexDirection: 'row', alignItems: 'center', gap: 10, padding: 13, borderRadius: 16, backgroundColor: '#edf4ff' },
  badge: { width: 38, height: 38, borderRadius: 14, alignItems: 'center', justifyContent: 'center', backgroundColor: colors.blue },
  badgeText: { color: colors.white, fontSize: 14, fontWeight: '900' }, summaryCopy: { flex: 1 }, summaryTitle: { color: colors.ink, fontSize: 11, fontWeight: '900' }, summaryNote: { color: colors.muted, fontSize: 8, marginTop: 3 },
  readAll: { paddingHorizontal: 10, paddingVertical: 8, borderRadius: 10, backgroundColor: colors.white }, readAllText: { color: colors.blue, fontSize: 8, fontWeight: '900' }, disabled: { opacity: .5 },
  feedback: { padding: 9, borderRadius: 9, color: '#176b49', backgroundColor: '#e9f8f0', fontSize: 9 }, feedbackError: { color: '#a12b20', backgroundColor: '#fff1ef' },
  card: { flexDirection: 'row', gap: 9, padding: 13, borderRadius: 14, borderWidth: 1, borderColor: colors.line, backgroundColor: colors.white }, loadMore: { minHeight: 42, alignItems: 'center', justifyContent: 'center', borderRadius: 11, backgroundColor: colors.blue }, loadMoreText: { color: colors.white, fontSize: 10, fontWeight: '900' }, moreError: { color: '#a12b20', fontSize: 10, textAlign: 'center' }, unread: { borderColor: '#cfdefb', backgroundColor: '#f8faff' }, dot: { width: 8, height: 8, marginTop: 4, borderRadius: 5, backgroundColor: '#c4ccd8' }, dotUnread: { backgroundColor: colors.blue }, copy: { flex: 1 }, row: { flexDirection: 'row', justifyContent: 'space-between', gap: 8 }, title: { flex: 1, color: colors.ink, fontSize: 10, fontWeight: '900' }, date: { color: colors.muted, fontSize: 8 }, body: { color: colors.muted, fontSize: 9, lineHeight: 14, marginTop: 5 }, tap: { color: colors.blue, fontSize: 8, fontWeight: '800', marginTop: 6 },
});
