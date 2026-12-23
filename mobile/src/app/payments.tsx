import { useEffect, useState } from 'react';
import { ActivityIndicator, Pressable, StyleSheet, View } from 'react-native';
import { LocalizedText as Text } from '@/localized-text';
import { formatLocaleDate, useLanguage } from '@/language-context';
import { useRouter } from 'expo-router';
import { AppPage, EmptyState } from '@/components/app-page';
import { SectionHeading, money } from '@/components/customer-ui';
import { useAuth } from '@/features/auth/auth-context';
import { useApiData } from '@/features/shared/use-api-data';
import { apiRequest } from '@/services/api/client';
import { colors } from '@/theme/tokens';

type Payment = { id: number; amount: number; currency: string; status: string; paid_at: string | null; service: string; provider: string; request_id: number | null };
type PaymentPage = { payments: Payment[]; next_page_url: string | null };
export default function PaymentsScreen() {
  const { locale } = useLanguage();
  const router = useRouter();
  const { token } = useAuth();
  const { data, loading, error, reload } = useApiData<PaymentPage>('/api/mobile/customer/payments');
  const [payments, setPayments] = useState<Payment[]>([]);
  const [nextPage, setNextPage] = useState<string | null>(null);
  const [loadingMore, setLoadingMore] = useState(false);
  const [moreError, setMoreError] = useState('');
  useEffect(() => {
    if (!data) return;
  // eslint-disable-next-line react-hooks/set-state-in-effect -- Sync the latest payment page into local pagination state.
    setPayments(data.payments);
    setNextPage(data.next_page_url);
    setMoreError('');
  }, [data]);

  const loadMore = async () => {
    if (!token || !nextPage || loadingMore) return;
    setLoadingMore(true);
    setMoreError('');
    try {
      const pageNumber = new URL(nextPage).searchParams.get('page');
      if (!pageNumber) throw new Error('Could not find the next payment page.');
      const page = await apiRequest<PaymentPage>(`/api/mobile/customer/payments?page=${encodeURIComponent(pageNumber)}`, {}, token);
      setPayments((current) => {
        const existingIds = new Set(current.map((item) => item.id));
        return [...current, ...page.payments.filter((item) => !existingIds.has(item.id))];
      });
      setNextPage(page.next_page_url);
    } catch (cause) {
      setMoreError(cause instanceof Error ? cause.message : 'Could not load more payments.');
    } finally {
      setLoadingMore(false);
    }
  };
  return <AppPage title="Payments" subtitle="Review payment records for your LocalPro jobs." loading={loading && !data} error={error} onRefresh={reload}>
    <View style={styles.banner}><Text style={styles.bannerIcon}>GH₵</Text><View style={styles.bannerCopy}><Text style={styles.bannerTitle}>Secure payments</Text><Text style={styles.bannerText}>Online checkout opens Paystack. LocalPro records a payment only after the server verifies it.</Text></View></View>
    <SectionHeading title="Payment history" />
    {!loading && !payments.length ? <EmptyState>Payments will appear here after a provider completes a job and you pay its final price.</EmptyState> : null}
    {payments.map((item) => <View key={item.id} style={styles.card}><View style={styles.cardTop}><View style={styles.serviceIcon}><Text style={styles.serviceGlyph}>₵</Text></View><View style={styles.details}><Text style={styles.service}>{item.service}</Text><Text style={styles.provider}>{item.provider}{item.paid_at ? ` · ${formatLocaleDate(item.paid_at, locale)}` : ''}</Text></View><Text style={[styles.status, item.status === 'paid' ? styles.paid : styles.pending]}>{item.status.replace('_', ' ')}</Text></View><View style={styles.bottom}><Text style={styles.amount}>{money(item.amount)}</Text>{item.status !== 'paid' && item.request_id ? <Pressable onPress={() => router.push({ pathname: '/requests', params: { filter: 'completed' } })} style={styles.retry}><Text style={styles.retryText}>Review job</Text></Pressable> : null}</View></View>)}
    {moreError ? <Text style={styles.moreError}>{moreError}</Text> : null}
    {nextPage ? <Pressable onPress={() => void loadMore()} disabled={loadingMore} style={[styles.loadMore, loadingMore && styles.loadMoreDisabled]}>{loadingMore ? <ActivityIndicator color={colors.white} size="small" /> : <Text style={styles.loadMoreText}>Load more payments</Text>}</Pressable> : null}
  </AppPage>;
}
const styles = StyleSheet.create({
  banner: { flexDirection: 'row', gap: 11, padding: 14, borderRadius: 16, backgroundColor: '#e8f7f1' }, bannerIcon: { width: 39, height: 39, lineHeight: 39, borderRadius: 14, textAlign: 'center', overflow: 'hidden', color: colors.white, backgroundColor: '#087b67', fontSize: 9, fontWeight: '900' }, bannerCopy: { flex: 1 }, bannerTitle: { color: colors.ink, fontSize: 11, fontWeight: '900' }, bannerText: { color: colors.muted, fontSize: 9, lineHeight: 14, marginTop: 3 },
  card: { padding: 13, borderRadius: 15, borderWidth: 1, borderColor: colors.line, backgroundColor: colors.white, gap: 10 }, loadMore: { minHeight: 42, alignItems: 'center', justifyContent: 'center', borderRadius: 11, backgroundColor: colors.blue }, loadMoreDisabled: { opacity: 0.65 }, loadMoreText: { color: colors.white, fontSize: 10, fontWeight: '900' }, moreError: { color: '#a12b20', fontSize: 10, textAlign: 'center' }, cardTop: { flexDirection: 'row', alignItems: 'center', gap: 9 }, serviceIcon: { width: 35, height: 35, borderRadius: 12, alignItems: 'center', justifyContent: 'center', backgroundColor: '#e8f7f1' }, serviceGlyph: { color: '#087b67', fontSize: 16, fontWeight: '900' }, details: { flex: 1 }, service: { color: colors.ink, fontSize: 10, fontWeight: '900' }, provider: { color: colors.muted, fontSize: 8, marginTop: 3 }, status: { paddingHorizontal: 8, paddingVertical: 5, borderRadius: 20, textTransform: 'capitalize', fontSize: 8, fontWeight: '900' }, paid: { color: '#147a52', backgroundColor: '#e5f7ee' }, pending: { color: '#9a6900', backgroundColor: '#fff4dc' }, bottom: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', paddingTop: 9, borderTopWidth: 1, borderTopColor: '#edf0f5' }, amount: { color: colors.ink, fontSize: 13, fontWeight: '900' }, retry: { paddingHorizontal: 10, paddingVertical: 7, borderRadius: 9, backgroundColor: '#edf4ff' }, retryText: { color: colors.blue, fontSize: 8, fontWeight: '900' },
});
