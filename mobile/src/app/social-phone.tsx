import { useState } from 'react';
import { useLocalSearchParams, useRouter } from 'expo-router';
import { AuthButton, AuthField, AuthMessage, AuthPage } from '@/features/auth/components/auth-ui';
import { ApiError, apiRequest } from '@/services/api/client';

export default function SocialPhoneScreen() {
  const params = useLocalSearchParams<{ socialToken?: string }>();
  const router = useRouter();
  const [phone, setPhone] = useState(''); const [busy, setBusy] = useState(false); const [error, setError] = useState('');
  const submit = async () => {
    if (!params.socialToken) { setError('This social sign-in session expired. Start again.'); return; }
    setBusy(true); setError('');
    try {
      const result = await apiRequest<{ challenge_token: string; phone: string; message: string; sms_sent: boolean }>('/api/mobile/auth/social/phone', { method: 'POST', body: JSON.stringify({ phone: phone.trim() }) }, params.socialToken);
      router.replace({ pathname: '/verify-phone', params: { challengeToken: result.challenge_token, phone: result.phone, message: result.message, smsSent: result.sms_sent ? '1' : '0' } });
    } catch (cause) { setError(cause instanceof ApiError ? Object.values(cause.errors).flat()[0] ?? cause.message : cause instanceof Error ? cause.message : 'Could not start phone verification.'); }
    finally { setBusy(false); }
  };
  return <AuthPage title="Verify your phone" subtitle="Add a Ghanaian mobile number to complete social sign-in."><AuthField label="Mobile number" value={phone} onChangeText={setPhone} keyboardType="phone-pad" autoComplete="tel" textContentType="telephoneNumber" placeholder="024 123 4567" /><AuthMessage message={error} error /><AuthButton label="Send verification code" busy={busy} onPress={() => void submit()} /></AuthPage>;
}
