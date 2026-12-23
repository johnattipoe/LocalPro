import { useState } from 'react';
import { useRouter } from 'expo-router';

import { AuthButton, AuthField, AuthLink, AuthMessage, AuthPage } from '@/features/auth/components/auth-ui';
import { apiRequest } from '@/services/api/client';
import { colors } from '@/theme/tokens';
import { StyleSheet, View } from 'react-native';
import { LocalizedText as Text } from '@/localized-text';

export default function ForgotPasswordScreen() {
  const router = useRouter();
  const [email, setEmail] = useState('');
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState('');
  const [error, setError] = useState(false);

  const submit = async () => {
    setMessage('');
    setError(false);
    if (!email.trim()) { setMessage('Enter the email address on your LocalPro account.'); setError(true); return; }
    setBusy(true);
    try {
      const result = await apiRequest<{ message: string }>('/api/mobile/auth/forgot-password', {
        method: 'POST', body: JSON.stringify({ email: email.trim() }),
      });
      setMessage(result.message);
    } catch (cause) {
      setMessage(cause instanceof Error ? cause.message : 'We could not send the reset email. Try again shortly.');
      setError(true);
    } finally {
      setBusy(false);
    }
  };

  return (
    <AuthPage title="Forgot your password?" subtitle="Enter your account email and we’ll send a secure reset link.">
      <AuthField label="Email address" value={email} onChangeText={setEmail} keyboardType="email-address" autoComplete="email" textContentType="emailAddress" placeholder="you@example.com" />
      <AuthMessage message={message} error={error} />
      <AuthButton label="Send reset link" busy={busy} onPress={submit} />
      <View style={styles.footer}><Text style={styles.footerText}>Remembered your password?</Text><AuthLink label="Sign in" onPress={() => router.replace('/login')} /></View>
    </AuthPage>
  );
}

const styles = StyleSheet.create({
  footer: { flexDirection: 'row', justifyContent: 'center', alignItems: 'center', gap: 7, marginTop: 8 },
  footerText: { color: colors.muted, fontSize: 12 },
});
