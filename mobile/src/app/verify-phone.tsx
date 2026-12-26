import { useEffect, useState } from 'react';
import { ActivityIndicator, Pressable, StyleSheet, View } from 'react-native';
import { LocalizedText as Text, LocalizedTextInput as TextInput } from '@/localized-text';
import { useLocalSearchParams, useRouter } from 'expo-router';

import { AuthButton, AuthField, AuthMessage, AuthPage } from '@/features/auth/components/auth-ui';
import { useAuth } from '@/features/auth/auth-context';
import { ApiError } from '@/services/api/client';
import { colors } from '@/theme/tokens';

export default function VerifyPhoneScreen() {
  const router = useRouter();
  const params = useLocalSearchParams<{ challengeToken?: string; phone?: string; phoneChange?: string; message?: string; smsSent?: string }>();
  const { verifyPhone, resendPhoneCode, changePendingPhone } = useAuth();
  const [code, setCode] = useState('');
  const [phone, setPhone] = useState(params.phone ?? '');
  const [challengeToken, setChallengeToken] = useState(params.challengeToken ?? '');
  const [message, setMessage] = useState(params.smsSent === '0' ? '' : params.message ?? '');
  const [error, setError] = useState(params.smsSent === '0' ? params.message ?? 'We could not send your SMS.' : '');
  const [busy, setBusy] = useState(false);
  const [resending, setResending] = useState(false);
  const [changingPhone, setChangingPhone] = useState(false);
  const [changeOpen, setChangeOpen] = useState(false);
  const [waitSeconds, setWaitSeconds] = useState(60);

  useEffect(() => {
    if (waitSeconds <= 0) return;
    const timer = setTimeout(() => setWaitSeconds((remaining) => remaining - 1), 1000);
    return () => clearTimeout(timer);
  }, [waitSeconds]);

  const submit = async () => {
    if (!challengeToken) {
      setError('This verification link is incomplete. Sign in again to request a new code.');
      return;
    }
    if (!/^\d{6}$/.test(code)) {
      setError('Enter the six-digit code from your SMS.');
      return;
    }
    setBusy(true); setError(''); setMessage('');
    try {
      const response = await verifyPhone(challengeToken, code);
      setMessage(response.message);
      if ('token' in response) {
        router.replace((response.user.role === 'provider' ? '/(tabs)/provider' : response.user.role === 'admin' ? '/admin' : '/(tabs)/home') as never);
      } else {
        setTimeout(() => router.back(), 700);
      }
    } catch (cause) {
      setError(cause instanceof ApiError ? Object.values(cause.errors).flat()[0] ?? cause.message : cause instanceof Error ? cause.message : 'Could not verify this code.');
    } finally { setBusy(false); }
  };

  const resend = async () => {
    if (!challengeToken || waitSeconds > 0) return;
    setResending(true); setError(''); setMessage('');
    try {
      const response = await resendPhoneCode(challengeToken);
      setMessage(response.message);
      setWaitSeconds(60);
    } catch (cause) {
      setError(cause instanceof ApiError ? cause.message : cause instanceof Error ? cause.message : 'Could not resend the code.');
    } finally { setResending(false); }
  };

  const updatePhone = async () => {
    if (!challengeToken) return;
    setChangingPhone(true); setError(''); setMessage('');
    try {
      const response = await changePendingPhone(challengeToken, phone.trim());
      setChallengeToken(response.challenge_token);
      setPhone(response.phone);
      setCode('');
      setWaitSeconds(60);
      if (response.sms_sent) setMessage(response.message);
      else setError(response.message);
    } catch (cause) {
      setError(cause instanceof ApiError ? Object.values(cause.errors).flat()[0] ?? cause.message : cause instanceof Error ? cause.message : 'Could not change your phone number.');
    } finally { setChangingPhone(false); }
  };

  return (
    <AuthPage title={params.phoneChange === '1' ? 'Verify your new number' : 'Verify your phone'} subtitle="One quick check to keep your LocalPro account safe.">
      <View style={styles.heroIcon}><Text style={styles.heroCheck}>✓</Text></View>
      <View style={styles.stepRow}><View style={styles.stepComplete}><Text style={styles.stepCheck}>✓</Text></View><View style={styles.stepLine} /><View style={styles.stepActive}><Text style={styles.stepNumber}>2</Text></View><View style={styles.stepLineMuted} /><View style={styles.stepPending}><Text style={styles.stepNumberMuted}>3</Text></View></View>
      <Text style={styles.stepLabel}>ACCOUNT SECURITY</Text>
      {!challengeToken ? <AuthMessage message="Your verification session is missing. Return to signup or sign in again to request a new code." error /> : null}
      {phone ? <View style={styles.phoneBadge}><View style={styles.smsIcon}><Text style={styles.smsIconText}>SMS</Text></View><View style={styles.phoneCopy}><Text style={styles.phoneLabel}>CODE SENT TO</Text><Text style={styles.phoneValue}>{phone}</Text></View></View> : null}
      <Text style={styles.codeLabel}>6-DIGIT VERIFICATION CODE</Text>
      <View style={styles.codeSlots}>
        {Array.from({ length: 6 }, (_, index) => <View key={index} style={[styles.codeSlot, index === code.length && styles.codeSlotActive]}><Text style={styles.codeDigit}>{code[index] ?? ''}</Text></View>)}
        <TextInput
          value={code}
          onChangeText={(value) => setCode(value.replace(/\D/g, '').slice(0, 6))}
          keyboardType="number-pad"
          autoComplete="one-time-code"
          textContentType="oneTimeCode"
          maxLength={6}
          style={styles.hiddenCodeInput}
          accessibilityLabel="Six-digit verification code"
        />
      </View>
      <Text style={styles.codeHint}>The code expires in 10 minutes.</Text>
      {message ? <AuthMessage message={message} /> : null}
      <AuthMessage message={error} error />
      <AuthButton label={params.phoneChange === '1' ? 'Verify new number' : 'Verify and continue'} busy={busy} onPress={submit} />
      <View style={styles.resendRow}>
        <Text style={styles.resendHint}>Didn’t receive it?</Text>
        {resending ? <ActivityIndicator size="small" color={colors.blue} /> : null}
        <Pressable onPress={() => void resend()} disabled={waitSeconds > 0 || !challengeToken || resending} accessibilityRole="button">
          <Text style={[styles.resendText, (waitSeconds > 0 || !challengeToken) && styles.resendDisabled]}>{waitSeconds > 0 ? `Resend in ${waitSeconds}s` : 'Send a new code'}</Text>
        </Pressable>
      </View>
      <View style={styles.changeDivider} />
      <Pressable onPress={() => setChangeOpen((open) => !open)} accessibilityRole="button" style={styles.changeToggle}>
        <Text style={styles.changeToggleText}>Wrong number?</Text><Text style={styles.changeToggleAction}>{changeOpen ? 'Close' : 'Change it'}</Text>
      </Pressable>
      {changeOpen ? <>
        <AuthField label="New Ghana mobile number" value={phone} onChangeText={setPhone} keyboardType="phone-pad" autoComplete="tel" textContentType="telephoneNumber" placeholder="024 000 0000" />
        <AuthButton label="Send code to this number" busy={changingPhone} onPress={() => void updatePhone()} />
      </> : null}
      <View style={styles.securityNote}><Text style={styles.securityDot}>•</Text><Text style={styles.securityText}>Your number is only used to secure your account.</Text></View>
    </AuthPage>
  );
}

const styles = StyleSheet.create({
  heroIcon: { alignSelf: 'center', width: 58, height: 58, marginTop: 2, marginBottom: 13, borderRadius: 19, alignItems: 'center', justifyContent: 'center', borderWidth: 1, borderColor: '#d5e5ff', backgroundColor: '#eaf2ff', shadowColor: colors.blue, shadowOpacity: .1, shadowRadius: 11, shadowOffset: { width: 0, height: 4 } },
  heroCheck: { color: colors.blue, fontSize: 28, fontWeight: '800' },
  stepRow: { flexDirection: 'row', alignItems: 'center', justifyContent: 'center', marginBottom: 7 },
  stepComplete: { width: 22, height: 22, borderRadius: 11, alignItems: 'center', justifyContent: 'center', backgroundColor: '#dff6ea' },
  stepCheck: { color: colors.green, fontSize: 12, fontWeight: '900' },
  stepActive: { width: 22, height: 22, borderRadius: 11, alignItems: 'center', justifyContent: 'center', backgroundColor: colors.blue },
  stepNumber: { color: colors.white, fontSize: 10, fontWeight: '900' },
  stepPending: { width: 22, height: 22, borderRadius: 11, alignItems: 'center', justifyContent: 'center', backgroundColor: '#edf1f7' },
  stepNumberMuted: { color: '#8997ae', fontSize: 10, fontWeight: '900' },
  stepLine: { width: 27, height: 2, backgroundColor: '#a8dfc1' },
  stepLineMuted: { width: 27, height: 2, backgroundColor: '#e3e9f2' },
  stepLabel: { color: colors.blue, fontSize: 8, fontWeight: '900', letterSpacing: 1.5, textAlign: 'center', marginBottom: 10 },
  phoneBadge: { flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 10, padding: 10, marginTop: 14, marginBottom: 15, borderRadius: 13, borderWidth: 1, borderColor: '#e7edf6', backgroundColor: '#f8faff' },
  smsIcon: { width: 33, height: 33, borderRadius: 11, alignItems: 'center', justifyContent: 'center', backgroundColor: '#e8f0ff' },
  smsIconText: { color: colors.blue, fontSize: 8, fontWeight: '900' },
  phoneCopy: { gap: 2 },
  phoneLabel: { color: colors.muted, fontSize: 7, letterSpacing: 1.1, fontWeight: '900' },
  phoneValue: { color: colors.ink, fontSize: 12, fontWeight: '900', letterSpacing: .2 },
  codeLabel: { color: colors.ink, fontSize: 10, fontWeight: '900', letterSpacing: .4, marginTop: 3 },
  codeSlots: { position: 'relative', flexDirection: 'row', justifyContent: 'space-between', gap: 6, marginTop: 8 },
  codeSlot: { flex: 1, height: 48, borderRadius: 11, borderWidth: 1, borderColor: '#d7e2f1', alignItems: 'center', justifyContent: 'center', backgroundColor: '#fbfdff' },
  codeSlotActive: { borderColor: colors.blue, backgroundColor: '#f7faff' },
  codeDigit: { color: colors.ink, fontSize: 19, fontWeight: '800' },
  hiddenCodeInput: { position: 'absolute', top: 0, right: 0, bottom: 0, left: 0, opacity: 0.02, color: 'transparent' },
  codeHint: { color: colors.muted, fontSize: 9, marginTop: 7 },
  resendRow: { minHeight: 39, marginTop: 7, flexDirection: 'row', justifyContent: 'center', alignItems: 'center', gap: 4 },
  resendHint: { color: colors.muted, fontSize: 10 },
  resendText: { color: colors.blue, fontSize: 10, fontWeight: '900', padding: 6 },
  resendDisabled: { color: colors.muted },
  changeDivider: { height: 1, marginTop: 2, backgroundColor: '#edf1f7' },
  changeToggle: { flexDirection: 'row', justifyContent: 'center', alignItems: 'center', gap: 5, paddingVertical: 11 },
  changeToggleText: { color: colors.muted, fontSize: 10 },
  changeToggleAction: { color: colors.blue, fontSize: 10, fontWeight: '900' },
  securityNote: { flexDirection: 'row', justifyContent: 'center', alignItems: 'center', gap: 6, marginTop: 13, paddingTop: 12, borderTopWidth: 1, borderTopColor: '#edf1f7' },
  securityDot: { color: colors.green, fontSize: 19, lineHeight: 18 },
  securityText: { color: colors.muted, fontSize: 8 },
});
