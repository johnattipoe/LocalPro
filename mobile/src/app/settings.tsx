import { useState } from 'react';
import { ActivityIndicator, StyleSheet, Switch, View } from 'react-native';
import { AppPage } from '@/components/app-page';
import { SectionHeading } from '@/components/customer-ui';
import { LocalizedText as Text } from '@/localized-text';
import { useAuth } from '@/features/auth/auth-context';
import { apiRequest } from '@/services/api/client';
import { useApiData } from '@/features/shared/use-api-data';
import { colors } from '@/theme/tokens';

type Preferences = { sms_enabled: boolean; sms_consent_at: string | null; phone_verified: boolean; phone: string | null };

export default function SettingsScreen() {
  const { token } = useAuth();
  const { data, loading, error, reload } = useApiData<Preferences>('/api/mobile/account/preferences');
  const [busy, setBusy] = useState(false);
  const [notice, setNotice] = useState('');
  const update = async (enabled: boolean) => {
    if (!token) return;
    setBusy(true); setNotice('');
    try {
      const result = await apiRequest<{ message: string }>('/api/mobile/account/preferences', { method: 'PATCH', body: JSON.stringify({ sms_notifications_enabled: enabled }) }, token);
      setNotice(result.message); await reload();
    } catch (cause) { setNotice(cause instanceof Error ? cause.message : 'Could not update notification preferences.'); }
    finally { setBusy(false); }
  };
  return <AppPage title="Notification preferences" subtitle="Choose how LocalPro sends service updates." loading={loading && !data} error={error} onRefresh={reload}>
    <View style={styles.card}><SectionHeading title="Text message updates" />
      <Text style={styles.body}>Receive booking and account updates by SMS. Standard message and data rates may apply.</Text>
      {data?.phone ? <Text style={styles.phone}>Phone: {data.phone}{data.phone_verified ? ' · verified' : ' · verification needed'}</Text> : <Text style={styles.phone}>Add and verify a phone number in your profile to enable SMS.</Text>}
      <View style={styles.row}><View style={styles.copy}><Text style={styles.title}>SMS notifications</Text><Text style={styles.body}>{data?.phone_verified ? 'You can change this preference at any time.' : 'Verify your phone before turning this on.'}</Text></View>{busy ? <ActivityIndicator color={colors.green} /> : <Switch value={data?.sms_enabled ?? false} onValueChange={(value) => void update(value)} disabled={!data?.phone_verified} trackColor={{ false: '#cbd2dc', true: '#087b67' }} />}</View>
      {notice ? <Text style={styles.notice}>{notice}</Text> : null}
    </View>
  </AppPage>;
}

const styles = StyleSheet.create({ card: { padding: 16, gap: 12, borderWidth: 1, borderColor: colors.line, borderRadius: 18, backgroundColor: colors.white }, body: { color: colors.muted, fontSize: 11, lineHeight: 17 }, phone: { color: colors.ink, fontSize: 10, fontWeight: '700' }, row: { flexDirection: 'row', alignItems: 'center', gap: 12, paddingTop: 13, borderTopWidth: 1, borderTopColor: '#edf0f5' }, copy: { flex: 1, gap: 4 }, title: { color: colors.ink, fontSize: 12, fontWeight: '900' }, notice: { color: '#157449', fontSize: 10, lineHeight: 15 } });
