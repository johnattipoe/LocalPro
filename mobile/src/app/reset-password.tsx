import { useState } from 'react';
import { StyleSheet, View } from 'react-native';
import { useLocalSearchParams, useRouter } from 'expo-router';

import { AuthButton, AuthField, AuthLink, AuthMessage, AuthPage } from '@/features/auth/components/auth-ui';
import { ApiError, apiRequest } from '@/services/api/client';

export default function ResetPasswordScreen() {
  const router = useRouter();
  const params = useLocalSearchParams<{ token?: string; email?: string }>();
  const token = Array.isArray(params.token) ? params.token[0] : params.token ?? '';
  const [email, setEmail] = useState(Array.isArray(params.email) ? params.email[0] : params.email ?? '');
  const [password, setPassword] = useState('');
  const [confirmation, setConfirmation] = useState('');
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState('');
  const [error, setError] = useState(false);

  const submit = async () => {
    setMessage('');
    setError(false);
    if (!token) { setMessage('This reset link is missing its token. Open the latest reset email link.'); setError(true); return; }
    if (!email.trim()) { setMessage('Enter the email address that received the reset link.'); setError(true); return; }
    if (password.length < 8) { setMessage('Use a password with at least 8 characters.'); setError(true); return; }
    if (password !== confirmation) { setMessage('The passwords do not match.'); setError(true); return; }
    setBusy(true);
    try {
      const result = await apiRequest<{ message: string }>('/api/mobile/auth/reset-password', {
        method: 'POST', body: JSON.stringify({ token, email: email.trim(), password, password_confirmation: confirmation }),
      });
      setMessage(result.message);
      setTimeout(() => router.replace('/login'), 900);
    } catch (cause) {
      setMessage(cause instanceof ApiError ? Object.values(cause.errors).flat()[0] ?? cause.message : cause instanceof Error ? cause.message : 'We could not reset your password.');
      setError(true);
    } finally {
      setBusy(false);
    }
  };

  return (
    <AuthPage title="Set a new password" subtitle="Choose a strong password you have not used before.">
      <AuthField label="Email address" value={email} onChangeText={setEmail} keyboardType="email-address" autoComplete="email" textContentType="emailAddress" placeholder="you@example.com" />
      <AuthField label="New password" value={password} onChangeText={setPassword} secureTextEntry autoComplete="new-password" textContentType="newPassword" placeholder="At least 8 characters" />
      <AuthField label="Confirm new password" value={confirmation} onChangeText={setConfirmation} secureTextEntry autoComplete="new-password" textContentType="newPassword" placeholder="Enter it again" />
      <AuthMessage message={message} error={error} />
      <AuthButton label="Reset password" busy={busy} onPress={submit} />
      <View style={styles.footer}><AuthLink label="Back to sign in" onPress={() => router.replace('/login')} /></View>
    </AuthPage>
  );
}

const styles = StyleSheet.create({ footer: { alignItems: 'center', marginTop: 5 } });
