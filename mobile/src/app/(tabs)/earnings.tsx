import { useState } from 'react';
import { ActivityIndicator, Modal, Pressable, StyleSheet, View } from 'react-native';
import { LocalizedText as Text, LocalizedTextInput as TextInput } from '@/localized-text';
import { formatLocaleDate, useLanguage } from '@/language-context';

import { AppPage, EmptyState } from '@/components/app-page';
import { SectionHeading } from '@/components/customer-ui';
import { useAuth } from '@/features/auth/auth-context';
import { useApiData } from '@/features/shared/use-api-data';
import { ApiError, apiRequest } from '@/services/api/client';
import { colors } from '@/theme/tokens';

type Payment = { id: number; amount: number; paid_at: string | null; service: string; customer: string; status: string };
type Payout = { id: number; amount: number; status: string; currency: string; created_at: string; processed_at: string | null };
type Pagination = { current_page: number; last_page: number; total: number };
type EarningsData = { total: number; available: number; verification_status: string; payments: Payment[]; payouts: Payout[]; payments_pagination: Pagination; payouts_pagination: Pagination };

export default function EarningsScreen() {
  const { locale } = useLanguage();
  const { token } = useAuth();
  const { data, loading, error, reload } = useApiData<EarningsData>('/api/mobile/provider/earnings');
  const [extraPayments, setExtraPayments] = useState<Payment[]>([]); const [extraPayouts, setExtraPayouts] = useState<Payout[]>([]);
  const [paymentsPage, setPaymentsPage] = useState(1); const [payoutsPage, setPayoutsPage] = useState(1);
  const [loadingPayments, setLoadingPayments] = useState(false); const [loadingPayouts, setLoadingPayouts] = useState(false);
  const [historyError, setHistoryError] = useState('');
  const [modal, setModal] = useState(false); const [amount, setAmount] = useState(''); const [busy, setBusy] = useState(false); const [notice, setNotice] = useState('');
  const payments = [...(data?.payments ?? []), ...extraPayments]; const payouts = [...(data?.payouts ?? []), ...extraPayouts];
  const loadMore = async (kind: 'payments' | 'payouts') => {
    if (!token || !data) return;
    const page = kind === 'payments' ? paymentsPage + 1 : payoutsPage + 1;
    const setHistoryLoading = kind === 'payments' ? setLoadingPayments : setLoadingPayouts;
    setHistoryLoading(true); setHistoryError('');
    try {
      const next = await apiRequest<EarningsData>(`/api/mobile/provider/earnings?${kind}_page=${page}`, {}, token);
      if (kind === 'payments') {
        setExtraPayments(current => [...current, ...next.payments.filter(item => !current.some(existing => existing.id === item.id) && !data.payments.some(existing => existing.id === item.id))]);
        setPaymentsPage(next.payments_pagination.current_page);
      } else {
        setExtraPayouts(current => [...current, ...next.payouts.filter(item => !current.some(existing => existing.id === item.id) && !data.payouts.some(existing => existing.id === item.id))]);
        setPayoutsPage(next.payouts_pagination.current_page);
      }
    } catch (cause) { setHistoryError(cause instanceof Error ? cause.message : 'Could not load more history.'); }
    finally { setHistoryLoading(false); }
  };
  const canRequestPayout = data?.verification_status === 'approved' && (data.available ?? 0) > 0;
  const requestPayout = async () => {
    if (data?.verification_status !== 'approved') { setNotice('Your profile needs approval before you can request a payout.'); return; }
    const payoutAmount = Number(amount.trim());
    if (!token || !amount.trim() || !Number.isFinite(payoutAmount) || payoutAmount <= 0) { setNotice('Enter a valid amount greater than zero.'); return; }
    if (payoutAmount > (data?.available ?? 0)) { setNotice('That amount is more than your available balance.'); return; }
    setBusy(true); setNotice('');
    try {
      const result = await apiRequest<{ message: string }>('/api/mobile/provider/payouts', { method: 'POST', body: JSON.stringify({ amount: payoutAmount }) }, token);
      setModal(false); setAmount(''); setNotice(result.message); await reload();
    } catch (cause) { setNotice(cause instanceof ApiError ? Object.values(cause.errors).flat()[0] ?? cause.message : cause instanceof Error ? cause.message : 'Could not request your payout.'); }
    finally { setBusy(false); }
  };

  return <>
    <AppPage title="Earnings & payouts" subtitle="See recorded customer payments and request a payout from your available balance." loading={loading && !data} error={error} onRefresh={reload}>
      <View style={styles.balanceCard}><Text style={styles.eyebrow}>AVAILABLE TO REQUEST</Text><Text style={styles.balance}>GH₵ {(data?.available ?? 0).toFixed(2)}</Text><Text style={styles.balanceNote}>Only successful payments not already allocated to another payout are included.</Text><Pressable disabled={!canRequestPayout} onPress={() => { setNotice(''); setModal(true); }} style={[styles.withdraw, !canRequestPayout && styles.disabled]}><Text style={styles.withdrawText}>{data?.verification_status === 'approved' ? 'Request payout' : 'Verification required'}</Text><Text style={styles.withdrawArrow}>›</Text></Pressable></View>
      {notice ? <Text style={[styles.notice, notice.includes('could not') && styles.noticeError]}>{notice}</Text> : null}
      {data?.verification_status !== 'approved' ? <View style={styles.verification}><Text style={styles.verifyIcon}>◷</Text><Text style={styles.verifyText}>Your profile needs approval before you can request a payout.</Text></View> : null}
      <View style={styles.stats}><View style={styles.stat}><Text style={styles.statValue}>GH₵ {(data?.total ?? 0).toFixed(2)}</Text><Text style={styles.statLabel}>Total paid through LocalPro</Text></View><View style={styles.stat}><Text style={styles.statValue}>{data?.payouts.length ?? 0}</Text><Text style={styles.statLabel}>Payout requests</Text></View></View>
      <SectionHeading title="Payout history" />
      {data && payoutsPage < data.payouts_pagination.last_page ? <Pressable disabled={loadingPayouts} onPress={() => void loadMore('payouts')} style={{ minHeight: 39, alignItems: 'center', justifyContent: 'center', borderRadius: 11, borderWidth: 1, borderColor: colors.line, backgroundColor: colors.white }}>{loadingPayouts ? <ActivityIndicator color={colors.green} /> : <Text style={{ color: colors.green, fontSize: 10, fontWeight: '900' }}>Load more payout history</Text>}</Pressable> : null}
      {!loading && !data?.payouts.length && !extraPayouts.length ? <EmptyState>Payout requests you send will appear here with their review status.</EmptyState> : null}
      {data?.payouts.map((payout) => <View key={payout.id} style={styles.rowCard}><View style={styles.payoutIcon}><Text style={styles.payoutGlyph}>↗</Text></View><View style={styles.rowCopy}><Text style={styles.rowTitle}>Payout request #{payout.id}</Text><Text style={styles.rowSub}>{formatLocaleDate(payout.created_at, locale)} · {payout.status}</Text></View><Text style={styles.amount}>GH₵ {payout.amount.toFixed(2)}</Text></View>)}
      {payouts.slice(data?.payouts.length ?? 0).map((payout) => <View key={payout.id} style={styles.rowCard}><View style={styles.payoutIcon}><Text style={styles.payoutGlyph}>↗</Text></View><View style={styles.rowCopy}><Text style={styles.rowTitle}>Payout request #{payout.id}</Text><Text style={styles.rowSub}>{formatLocaleDate(payout.created_at, locale)} · {payout.status}</Text></View><Text style={styles.amount}>GH₵ {payout.amount.toFixed(2)}</Text></View>)}
      <SectionHeading title="Customer payments" />
      {data && paymentsPage < data.payments_pagination.last_page ? <Pressable disabled={loadingPayments} onPress={() => void loadMore('payments')} style={{ minHeight: 39, alignItems: 'center', justifyContent: 'center', borderRadius: 11, borderWidth: 1, borderColor: colors.line, backgroundColor: colors.white }}>{loadingPayments ? <ActivityIndicator color={colors.green} /> : <Text style={{ color: colors.green, fontSize: 10, fontWeight: '900' }}>Load more payments</Text>}</Pressable> : null}
      {!loading && !data?.payments.length && !extraPayments.length ? <EmptyState>Payments associated with your bookings will appear here after they are paid.</EmptyState> : null}
      {data?.payments.map((payment) => <View key={payment.id} style={styles.rowCard}><View style={[styles.payoutIcon, styles.paymentIcon]}><Text style={[styles.payoutGlyph, styles.paymentGlyph]}>✓</Text></View><View style={styles.rowCopy}><Text style={styles.rowTitle}>{payment.service}</Text><Text style={styles.rowSub}>{payment.customer} · {payment.paid_at ? formatLocaleDate(payment.paid_at, locale) : 'Date pending'}</Text></View><Text style={styles.amount}>GH₵ {payment.amount.toFixed(2)}</Text></View>)}
      {payments.slice(data?.payments.length ?? 0).map((payment) => <View key={payment.id} style={styles.rowCard}><View style={[styles.payoutIcon, styles.paymentIcon]}><Text style={[styles.payoutGlyph, styles.paymentGlyph]}>✓</Text></View><View style={styles.rowCopy}><Text style={styles.rowTitle}>{payment.service}</Text><Text style={styles.rowSub}>{payment.customer} · {payment.paid_at ? formatLocaleDate(payment.paid_at, locale) : 'Date pending'}</Text></View><Text style={styles.amount}>GH₵ {payment.amount.toFixed(2)}</Text></View>)}
      {historyError ? <Text style={{ color: '#a12b20', fontSize: 10, textAlign: 'center', padding: 8 }}>{historyError}</Text> : null}
      <Text style={styles.disclaimer}>Payout requests are reviewed by LocalPro administrators. Sending a request does not mean a transfer has been made.</Text>
    </AppPage>
    <Modal visible={modal} transparent animationType="slide" onRequestClose={() => setModal(false)}><View style={styles.shade}><View style={styles.modal}><Text style={styles.eyebrow}>PAYOUT REQUEST</Text><Text style={styles.modalTitle}>Choose an amount</Text><Text style={styles.modalSub}>Available: GH₵ {(data?.available ?? 0).toFixed(2)}</Text><TextInput value={amount} onChangeText={setAmount} keyboardType="decimal-pad" placeholder="Amount in GH₵" placeholderTextColor={colors.muted} style={styles.input} />{notice ? <Text style={styles.noticeError}>{notice}</Text> : null}<Pressable disabled={busy} onPress={() => void requestPayout()} style={styles.confirm}>{busy ? <ActivityIndicator color={colors.white} /> : <Text style={styles.withdrawText}>Send payout request</Text>}</Pressable><Pressable onPress={() => setModal(false)} style={styles.cancel}><Text style={styles.cancelText}>Cancel</Text></Pressable></View></View></Modal>
  </>;
}

const styles = StyleSheet.create({
  balanceCard: { padding: 18, borderRadius: 21, backgroundColor: '#0e4438' }, eyebrow: { color: '#a8e0ce', fontSize: 8, letterSpacing: 1.3, fontWeight: '900' }, balance: { color: colors.white, fontSize: 30, fontWeight: '900', marginTop: 7 }, balanceNote: { color: '#d2e9e2', fontSize: 9, lineHeight: 14, marginTop: 5 }, withdraw: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', paddingHorizontal: 13, minHeight: 41, marginTop: 14, borderRadius: 11, backgroundColor: '#0a9c74' }, withdrawText: { color: colors.white, fontSize: 10, fontWeight: '900' }, withdrawArrow: { color: colors.white, fontSize: 19 }, disabled: { opacity: .48 }, notice: { color: '#157449', fontSize: 10, padding: 10, borderRadius: 10, backgroundColor: '#eaf8f1' }, noticeError: { color: '#a12b20', fontSize: 10, padding: 8, borderRadius: 10, backgroundColor: '#fff1ef' }, verification: { flexDirection: 'row', alignItems: 'center', gap: 8, padding: 11, borderRadius: 12, backgroundColor: '#fff5e8' }, verifyIcon: { color: '#c17a00', fontSize: 15 }, verifyText: { flex: 1, color: '#87621d', fontSize: 9, lineHeight: 13 }, stats: { flexDirection: 'row', gap: 8 }, stat: { flex: 1, minHeight: 71, justifyContent: 'center', padding: 11, borderRadius: 14, backgroundColor: colors.white, borderWidth: 1, borderColor: colors.line }, statValue: { color: colors.ink, fontSize: 15, fontWeight: '900' }, statLabel: { color: colors.muted, fontSize: 8, marginTop: 5 }, rowCard: { flexDirection: 'row', alignItems: 'center', gap: 9, padding: 11, borderWidth: 1, borderColor: colors.line, borderRadius: 14, backgroundColor: colors.white }, payoutIcon: { width: 34, height: 34, borderRadius: 12, alignItems: 'center', justifyContent: 'center', backgroundColor: '#fff2de' }, payoutGlyph: { color: '#ca8200', fontSize: 16, fontWeight: '900' }, paymentIcon: { backgroundColor: '#e5f7ed' }, paymentGlyph: { color: '#13814c' }, rowCopy: { flex: 1 }, rowTitle: { color: colors.ink, fontSize: 10, fontWeight: '900' }, rowSub: { color: colors.muted, fontSize: 8, marginTop: 3, textTransform: 'capitalize' }, amount: { color: '#087b67', fontSize: 10, fontWeight: '900' }, disclaimer: { color: colors.muted, fontSize: 8, lineHeight: 13, textAlign: 'center', paddingHorizontal: 12 }, shade: { flex: 1, justifyContent: 'flex-end', backgroundColor: 'rgba(10,25,45,.48)' }, modal: { padding: 21, paddingBottom: 32, borderTopLeftRadius: 23, borderTopRightRadius: 23, backgroundColor: colors.white, gap: 10 }, modalTitle: { color: colors.ink, fontSize: 19, fontWeight: '900' }, modalSub: { color: colors.muted, fontSize: 10 }, input: { minHeight: 45, borderWidth: 1, borderColor: colors.line, borderRadius: 11, paddingHorizontal: 12, color: colors.ink, fontSize: 12 }, confirm: { minHeight: 45, alignItems: 'center', justifyContent: 'center', borderRadius: 11, backgroundColor: '#087b67' }, cancel: { alignItems: 'center', padding: 8 }, cancelText: { color: colors.muted, fontSize: 10, fontWeight: '800' },
});
