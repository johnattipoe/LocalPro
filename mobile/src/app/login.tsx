import { useState } from 'react';
import { Pressable, StyleSheet, View } from 'react-native';
import { LocalizedText as Text } from '@/localized-text';
import { useRouter } from 'expo-router';

import { AuthButton, AuthField, AuthLink, AuthMessage, AuthPage } from '@/features/auth/components/auth-ui';
import { useAuth } from '@/features/auth/auth-context';
import { ApiError } from '@/services/api/client';
import { colors } from '@/theme/tokens';

function errorMessage(error: unknown) {
  if (error instanceof ApiError) return Object.values(error.errors).flat()[0] ?? error.message;
  return error instanceof Error ? error.message : 'We could not sign you in. Please try again.';
}

export default function LoginScreen() {
  const router = useRouter();
  const { signIn, signInWithSocial, loading } = useAuth();
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const [busy, setBusy] = useState(false);
  const [socialBusy, setSocialBusy] = useState<'google' | 'facebook' | null>(null);
  const [error, setError] = useState('');
  const [visible, setVisible] = useState(false);

  const submit = async () => {
    setError('');
    if (!email.trim() || !password) return setError('Enter your email address and password.');
    setBusy(true);
    try {
      const response = await signIn(email.trim(), password);
      if ('verification_required' in response) {
        if (!response.challenge_token) throw new Error(response.message || 'Phone verification is required. Please try again shortly.');
        router.replace({ pathname: '/verify-phone', params: { challengeToken: response.challenge_token, phone: response.phone, message: response.message, smsSent: response.sms_sent ? '1' : '0' } });
        return;
      }
      router.replace((response.user.role === 'provider' ? '/(tabs)/provider' : response.user.role === 'admin' ? '/admin' : '/(tabs)/home') as never);
    } catch (cause) {
      setError(errorMessage(cause));
    } finally {
      setBusy(false);
    }
  };

  const socialSignIn = async (provider: 'google' | 'facebook') => {
    setError(''); setSocialBusy(provider);
    try {
      const response = await signInWithSocial(provider);
      if ('verification_required' in response) {
        if ('needs_phone' in response) {
          router.replace({ pathname: '/social-phone', params: { socialToken: response.social_token } } as never);
          return;
        }
        if (!response.challenge_token) throw new Error(response.message || 'Phone verification is required.');
        router.replace({ pathname: '/verify-phone', params: { challengeToken: response.challenge_token, phone: response.phone, message: response.message, smsSent: response.sms_sent ? '1' : '0' } });
        return;
      }
      router.replace((response.user.role === 'provider' ? '/(tabs)/provider' : response.user.role === 'admin' ? '/admin' : '/(tabs)/home') as never);
    } catch (cause) { setError(errorMessage(cause)); }
    finally { setSocialBusy(null); }
  };

  if (loading) return <AuthPage title="Welcome back" subtitle="Checking your LocalPro account…"><AuthMessage message="Loading your secure session." /></AuthPage>;

  return (
    <AuthPage title="Welcome back" subtitle="Sign in to your LocalPro account to continue.">
      <AuthField label="Email address" value={email} onChangeText={setEmail} keyboardType="email-address" autoComplete="email" textContentType="emailAddress" placeholder="you@example.com" returnKeyType="next" />
      <View style={styles.passwordField}>
        <AuthField label="Password" value={password} onChangeText={setPassword} secureTextEntry={!visible} autoComplete="current-password" textContentType="password" placeholder="Enter your password" returnKeyType="go" onSubmitEditing={submit} />
        <Pressable onPress={() => setVisible(!visible)} style={styles.visibility}><Text style={styles.visibilityText}>{visible ? 'Hide' : 'Show'}</Text></Pressable>
      </View>
      <View style={styles.row}><View /><AuthLink label="Forgot password?" onPress={() => router.push('/forgot-password')} /></View>
      <AuthMessage message={error} error />
      <AuthButton label="Sign in" busy={busy} onPress={submit} />
      <View style={styles.socialButtons}><AuthButton label={socialBusy === 'google' ? 'Opening Google…' : 'Continue with Google'} busy={socialBusy === 'google'} onPress={() => void socialSignIn('google')} /><AuthButton label={socialBusy === 'facebook' ? 'Opening Facebook…' : 'Continue with Facebook'} busy={socialBusy === 'facebook'} onPress={() => void socialSignIn('facebook')} /></View>
      <View style={styles.bottomRow}><Text style={styles.bottomText}>New to LocalPro?</Text><AuthLink label="Create account" onPress={() => router.push('/register')} /></View>
    </AuthPage>
  );
}

const styles = StyleSheet.create({
  passwordField: { position: 'relative' },
  visibility: { position: 'absolute', right: 12, bottom: 11, padding: 4 },
  visibilityText: { color: colors.blue, fontSize: 11, fontWeight: '800' },
  row: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', marginTop: -3 },
  bottomRow: { flexDirection: 'row', justifyContent: 'center', alignItems: 'center', gap: 7, marginTop: 8 },
  bottomText: { color: colors.muted, fontSize: 12 },
  socialButtons: { gap: 8, marginTop: 2 },
});
