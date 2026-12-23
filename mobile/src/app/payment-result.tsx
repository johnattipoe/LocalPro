import { useEffect, useState } from 'react';
import { ActivityIndicator, Pressable, StyleSheet, View } from 'react-native';
import { LocalizedText as Text } from '@/localized-text';
import { useLanguage } from '@/language-context';
import { useLocalSearchParams, useRouter } from 'expo-router';
import { AuthPage } from '@/features/auth/components/auth-ui';
import { useAuth } from '@/features/auth/auth-context';
import { apiRequest } from '@/services/api/client';
import { colors } from '@/theme/tokens';

export default function PaymentResultScreen() {
  const { t } = useLanguage();
  const params = useLocalSearchParams<{ reference?: string }>();
  const reference = Array.isArray(params.reference) ? params.reference[0] : params.reference;
  const router = useRouter();
  const { token } = useAuth();
  const [state, setState] = useState<'checking' | 'paid' | 'pending' | 'error'>('checking');
  const [message, setMessage] = useState('Checking payment status securely with Paystack…');
  const [retryKey, setRetryKey] = useState(0);

  useEffect(() => {
    let active = true;
    let waitTimer: ReturnType<typeof setTimeout> | undefined;
    const wait = () => new Promise<void>((resolve) => {
      waitTimer = setTimeout(resolve, 2500);
    });
    const verify = async () => {
      if (!reference || !token) {
        setState('error');
        setMessage('We could not find the payment reference. Open Payments to check your latest status.');
        return;
      }
      setState('checking');
      setMessage('Checking payment status securely with Paystack…');
      try {
        for (let attempt = 0; attempt < 5; attempt += 1) {
          const result = await apiRequest<{ confirmed: boolean; message: string }>('/api/mobile/customer/payments/verify', { method: 'POST', body: JSON.stringify({ reference }) }, token);
          if (!active) return;
          if (result.confirmed) {
            setState('paid');
            setMessage(result.message);
            return;
          }
          if (attempt < 4) {
            setMessage(`${t('Payment is still processing. Checking again')} (${attempt + 2} ${t('of')} 5)…`);
            await wait();
            if (!active) return;
          }
        }
        setState('pending');
        setMessage('Payment is not confirmed yet. Wait a moment, then retry verification or check Payments.');
      } catch (cause) {
        if (active) {
          setState('error');
          setMessage(cause instanceof Error ? cause.message : 'Payment confirmation is not available yet.');
        }
      }
    };
    void verify();
    return () => {
      active = false;
      if (waitTimer) clearTimeout(waitTimer);
    };
  }, [reference, retryKey, t, token]);

  return <AuthPage title={state === 'paid' ? 'Payment confirmed' : state === 'checking' ? 'Verifying payment' : 'Payment update'} subtitle="Your payment status is checked by LocalPro’s server.">
    <View style={styles.panel}><View style={[styles.mark, state === 'paid' && styles.success]}>{state === 'checking' ? <ActivityIndicator color={colors.blue} /> : <Text style={styles.markText}>{state === 'paid' ? '✓' : '!'}</Text>}</View><Text style={styles.message}>{message}</Text>{(state === 'pending' || state === 'error') && reference && token ? <Pressable onPress={() => setRetryKey((current) => current + 1)} style={styles.retry}><Text style={styles.retryText}>Retry verification</Text></Pressable> : null}<Pressable onPress={() => router.replace('/payments')} style={styles.primary}><Text style={styles.primaryText}>View payments</Text></Pressable><Pressable onPress={() => router.replace('/requests')} style={styles.secondary}><Text style={styles.secondaryText}>Return to requests</Text></Pressable></View>
  </AuthPage>;
}
const styles = StyleSheet.create({ panel: { alignItems: 'center', padding: 20, borderRadius: 20, backgroundColor: colors.white }, mark: { width: 52, height: 52, alignItems: 'center', justifyContent: 'center', borderRadius: 18, backgroundColor: '#eaf1ff' }, success: { backgroundColor: '#e5f7ee' }, markText: { color: colors.blue, fontSize: 25, fontWeight: '900' }, message: { marginTop: 14, color: colors.ink, fontSize: 12, lineHeight: 19, textAlign: 'center' }, primary: { width: '100%', minHeight: 44, marginTop: 19, alignItems: 'center', justifyContent: 'center', borderRadius: 11, backgroundColor: colors.blue }, primaryText: { color: colors.white, fontSize: 10, fontWeight: '900' }, retry: { width: '100%', minHeight: 42, marginTop: 12, alignItems: 'center', justifyContent: 'center', borderWidth: 1, borderColor: colors.blue, borderRadius: 11 }, retryText: { color: colors.blue, fontSize: 10, fontWeight: '900' }, secondary: { padding: 12 }, secondaryText: { color: colors.muted, fontSize: 10, fontWeight: '800' } });
