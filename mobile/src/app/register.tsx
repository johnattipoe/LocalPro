import { useEffect, useState } from 'react';
import { Pressable, ScrollView, StyleSheet, View } from 'react-native';
import { LocalizedText as Text } from '@/localized-text';
import { useRouter } from 'expo-router';

import { AuthButton, AuthField, AuthLink, AuthMessage, AuthPage } from '@/features/auth/components/auth-ui';
import { useAuth } from '@/features/auth/auth-context';
import { usePlatformConfig } from '@/features/shared/use-platform-config';
import { ApiError } from '@/services/api/client';
import { colors } from '@/theme/tokens';

function errorMessage(error: unknown) {
  if (error instanceof ApiError) return Object.values(error.errors).flat()[0] ?? error.message;
  return error instanceof Error ? error.message : 'We could not create your account. Please try again.';
}

export default function RegisterScreen() {
  const router = useRouter();
  const { signUp, signInWithSocial } = useAuth();
  const { config, loading: configLoading, error: configError } = usePlatformConfig();
  const [name, setName] = useState('');
  const [email, setEmail] = useState('');
  const [phone, setPhone] = useState('');
  const [city, setCity] = useState('Ho');
  const [role, setRole] = useState<'customer' | 'provider'>('customer');
  const [profession, setProfession] = useState('');
  const [password, setPassword] = useState('');
  const [confirmation, setConfirmation] = useState('');
  const [busy, setBusy] = useState(false);
  const [socialBusy, setSocialBusy] = useState<'google' | 'facebook' | null>(null);
  const [error, setError] = useState('');
  const [visible, setVisible] = useState(false);

  useEffect(() => {
    // eslint-disable-next-line react-hooks/set-state-in-effect -- Select the first configured city after the async platform config loads.
    if (config?.cities.length && !config.cities.includes(city)) setCity(config.cities[0]);
  }, [config, city]);

  const submit = async () => {
    setError('');
    if (!config || !config.registration_open) return setError('Registration is currently unavailable.');
    if (password.length < 8) return setError('Use a password with at least 8 characters.');
    if (password !== confirmation) return setError('The passwords do not match.');
    if (role === 'provider' && !profession.trim()) return setError('Enter the service you provide.');
    setBusy(true);
    try {
      const response = await signUp({
        name: name.trim(), email: email.trim(), phone: phone.trim(), city, role,
        profession: profession.trim(), password, password_confirmation: confirmation,
      });
      if ('verification_required' in response) {
        if (!response.challenge_token) throw new Error(response.message || 'Your account was created, but a verification session could not be started. Please sign in again shortly.');
        router.replace({ pathname: '/verify-phone', params: { challengeToken: response.challenge_token, phone: response.phone, message: response.message, smsSent: response.sms_sent ? '1' : '0' } });
        return;
      }
      router.replace(response.user.role === 'provider' ? '/(tabs)/provider' : '/(tabs)/home');
    } catch (cause) {
      setError(errorMessage(cause));
    } finally {
      setBusy(false);
    }
  };

  const socialRegister = async (provider: 'google' | 'facebook') => {
    if (!config?.registration_open) return setError('Registration is currently unavailable.');
    setSocialBusy(provider); setError('');
    try {
      const response = await signInWithSocial(provider, role);
      if ('verification_required' in response) {
        if ('needs_phone' in response) {
          router.replace({ pathname: '/social-phone', params: { socialToken: response.social_token } } as never);
          return;
        }
        if (!response.challenge_token) throw new Error(response.message || 'Phone verification is required.');
        router.replace({ pathname: '/verify-phone', params: { challengeToken: response.challenge_token, phone: response.phone, message: response.message, smsSent: response.sms_sent ? '1' : '0' } });
        return;
      }
      router.replace((response.user.role === 'provider' ? '/(tabs)/provider' : '/(tabs)/home') as never);
    } catch (cause) { setError(errorMessage(cause)); }
    finally { setSocialBusy(null); }
  };

  return (
    <AuthPage title="Create your account" subtitle="Join your local community and get more done with LocalPro.">
      <ScrollView nestedScrollEnabled keyboardShouldPersistTaps="handled" showsVerticalScrollIndicator={false} style={styles.fields}>
        {configLoading ? <Text style={styles.configMessage}>Loading account settings…</Text> : null}
        {configError ? <Text style={styles.configError}>Could not load registration settings: {configError}</Text> : null}
        {config && !config.registration_open ? <Text style={styles.configMessage}>New account registration is temporarily paused. Please sign in or try again later.</Text> : null}
        {config?.registration_open ? <>
        <AuthField label="Full name" value={name} onChangeText={setName} autoComplete="name" textContentType="name" placeholder="Your full name" />
        <AuthField label="Email address" value={email} onChangeText={setEmail} keyboardType="email-address" autoComplete="email" textContentType="emailAddress" placeholder="you@example.com" />
        <AuthField label="Phone number (required)" value={phone} onChangeText={setPhone} keyboardType="phone-pad" autoComplete="tel" textContentType="telephoneNumber" placeholder="024 000 0000" />
        <Text style={styles.label}>I am joining as</Text>
        <View style={styles.segment}>
          {(['customer', 'provider'] as const).map((option) => <Pressable key={option} onPress={() => setRole(option)} style={[styles.segmentOption, role === option && styles.segmentSelected]}><Text style={[styles.segmentText, role === option && styles.segmentTextSelected]}>{option === 'customer' ? 'Customer' : 'Service provider'}</Text></Pressable>)}
        </View>
        {role === 'provider' && <AuthField label="Your profession" value={profession} onChangeText={setProfession} placeholder="e.g. Plumber" />}
        <Text style={styles.label}>Your city</Text>
        <View style={styles.cities}>{config.cities.map((item) => <Pressable key={item} onPress={() => setCity(item)} style={[styles.city, city === item && styles.citySelected]}><Text style={[styles.cityText, city === item && styles.cityTextSelected]}>{item}</Text></Pressable>)}</View>
        <View style={styles.passwordWrap}>
          <AuthField label="Password" value={password} onChangeText={setPassword} secureTextEntry={!visible} autoComplete="new-password" textContentType="newPassword" placeholder="At least 8 characters" />
          <Pressable onPress={() => setVisible(!visible)} style={styles.visibility}><Text style={styles.visibilityText}>{visible ? 'Hide' : 'Show'}</Text></Pressable>
        </View>
        <AuthField label="Confirm password" value={confirmation} onChangeText={setConfirmation} secureTextEntry={!visible} autoComplete="new-password" textContentType="newPassword" placeholder="Enter your password again" />
        </> : null}
      </ScrollView>
      <AuthMessage message={error} error />
      {config?.registration_open ? <AuthButton label={role === 'provider' ? 'Create provider account' : 'Create account'} busy={busy} onPress={submit} /> : null}
      {config?.registration_open ? <View style={styles.socialButtons}><AuthButton label={socialBusy === 'google' ? 'Opening Google…' : `Continue with Google as ${role}`} busy={socialBusy === 'google'} onPress={() => void socialRegister('google')} /><AuthButton label={socialBusy === 'facebook' ? 'Opening Facebook…' : `Continue with Facebook as ${role}`} busy={socialBusy === 'facebook'} onPress={() => void socialRegister('facebook')} /></View> : null}
      <View style={styles.footer}><Text style={styles.footerText}>Already have an account?</Text><AuthLink label="Sign in" onPress={() => router.replace('/login')} /></View>
    </AuthPage>
  );
}

const styles = StyleSheet.create({
  fields: { maxHeight: 440 },
  configMessage: { color: colors.muted, fontSize: 12, lineHeight: 18, paddingVertical: 18 },
  configError: { color: '#a12b20', fontSize: 12, lineHeight: 18, paddingVertical: 18 },
  label: { color: colors.ink, fontSize: 12, fontWeight: '800', marginTop: 13, marginBottom: 6 },
  segment: { flexDirection: 'row', padding: 4, borderRadius: 13, backgroundColor: '#f0f4fa', gap: 5 },
  segmentOption: { flex: 1, minHeight: 41, justifyContent: 'center', alignItems: 'center', borderRadius: 10 },
  segmentSelected: { backgroundColor: colors.white, ...{ elevation: 1 } },
  segmentText: { color: colors.muted, fontSize: 11, fontWeight: '700' },
  segmentTextSelected: { color: colors.blue, fontWeight: '900' },
  cities: { flexDirection: 'row', flexWrap: 'wrap', gap: 7 },
  city: { paddingVertical: 8, paddingHorizontal: 13, borderRadius: 18, borderWidth: 1, borderColor: '#d7e2f1', backgroundColor: '#fbfdff' },
  citySelected: { borderColor: colors.blue, backgroundColor: '#edf4ff' },
  cityText: { color: colors.muted, fontSize: 11, fontWeight: '700' },
  cityTextSelected: { color: colors.blue, fontWeight: '900' },
  passwordWrap: { position: 'relative' },
  visibility: { position: 'absolute', right: 12, bottom: 11, padding: 4 },
  visibilityText: { color: colors.blue, fontSize: 11, fontWeight: '800' },
  footer: { flexDirection: 'row', justifyContent: 'center', alignItems: 'center', gap: 7, marginTop: 7 },
  footerText: { color: colors.muted, fontSize: 12 },
  socialButtons: { gap: 8, marginTop: 8 },
});
