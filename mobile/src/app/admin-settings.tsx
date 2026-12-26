import { useState } from 'react';
import { ActivityIndicator, Pressable, StyleSheet, Switch, TextInput, View } from 'react-native';
import { AppPage } from '@/components/app-page';
import { SectionHeading } from '@/components/customer-ui';
import { LocalizedText as Text } from '@/localized-text';
import { useAuth } from '@/features/auth/auth-context';
import { useApiData } from '@/features/shared/use-api-data';
import { apiRequest } from '@/services/api/client';
import { colors } from '@/theme/tokens';

type Settings = { app_name: string; support_email: string; support_phone: string; service_region: string; cities: string[]; registration_open: boolean; commission_percentage: number; minimum_payout: number; maximum_payout: number | null; otp_expiry_minutes: number; otp_max_attempts: number; otp_resend_cooldown_seconds: number; otp_max_sends_per_hour: number };
type SettingsData = { settings: Settings; changes: { id: number; admin: string | null; key: string; created_at: string | null }[] };

export default function AdminSettingsScreen() {
  const { user, token } = useAuth();
  const { data, loading, error, reload } = useApiData<SettingsData>('/api/mobile/admin/settings');
  const [draft, setDraft] = useState<Settings | null>(null); const [saving, setSaving] = useState(false); const [notice, setNotice] = useState('');
  const currentSettings = draft ?? data?.settings ?? null;
  const set = <K extends keyof Settings>(key: K, value: Settings[K]) => {
    if (currentSettings) setDraft({ ...currentSettings, [key]: value });
  };
  const save = async () => {
    if (!currentSettings || !token) return;
    setSaving(true); setNotice('');
    try { const result = await apiRequest<{ message: string; settings: Settings }>('/api/mobile/admin/settings', { method: 'PUT', body: JSON.stringify({ ...currentSettings, cities: currentSettings.cities.map((city) => city.trim()).filter(Boolean) }) }, token); setDraft(result.settings); setNotice(result.message); await reload(); }
    catch (cause) { setNotice(cause instanceof Error ? cause.message : 'Could not save platform settings.'); }
    finally { setSaving(false); }
  };
  if (user?.role !== 'admin') return <AppPage title="Administrator access" subtitle="Sign in with an administrator account to continue." />;
  return <AppPage title="Platform settings" subtitle="Changes are validated and recorded in the admin audit history." loading={loading && !data} error={error} onRefresh={reload}>
    {currentSettings ? <View style={styles.form}><SectionHeading title="Marketplace" /><Field label="App name" value={currentSettings.app_name} onChange={(value) => set('app_name', value)} /><Field label="Support email" value={currentSettings.support_email ?? ''} onChange={(value) => set('support_email', value)} /><Field label="Support phone" value={currentSettings.support_phone ?? ''} onChange={(value) => set('support_phone', value)} /><Field label="Service region" value={currentSettings.service_region} onChange={(value) => set('service_region', value)} /><Field label="Cities (comma separated)" value={currentSettings.cities.join(', ')} onChange={(value) => set('cities', value.split(',').map((city) => city.trim()))} /><View style={styles.switchRow}><Text style={styles.label}>Registration open</Text><Switch value={currentSettings.registration_open} onValueChange={(value) => set('registration_open', value)} /></View><View style={styles.two}><Field label="Commission %" value={String(currentSettings.commission_percentage)} keyboardType="decimal-pad" onChange={(value) => set('commission_percentage', Number(value) || 0)} /><Field label="Minimum payout" value={String(currentSettings.minimum_payout)} keyboardType="decimal-pad" onChange={(value) => set('minimum_payout', Number(value) || 0)} /></View><Field label="Maximum payout (blank for none)" value={currentSettings.maximum_payout == null ? '' : String(currentSettings.maximum_payout)} keyboardType="decimal-pad" onChange={(value) => set('maximum_payout', value.trim() ? Number(value) : null)} /><SectionHeading title="Phone verification limits" /><View style={styles.two}><Field label="Code expiry (minutes)" value={String(currentSettings.otp_expiry_minutes)} keyboardType="number-pad" onChange={(value) => set('otp_expiry_minutes', Number(value) || 5)} /><Field label="Max attempts" value={String(currentSettings.otp_max_attempts)} keyboardType="number-pad" onChange={(value) => set('otp_max_attempts', Number(value) || 3)} /></View><View style={styles.two}><Field label="Resend cooldown (seconds)" value={String(currentSettings.otp_resend_cooldown_seconds)} keyboardType="number-pad" onChange={(value) => set('otp_resend_cooldown_seconds', Number(value) || 30)} /><Field label="Sends per hour" value={String(currentSettings.otp_max_sends_per_hour)} keyboardType="number-pad" onChange={(value) => set('otp_max_sends_per_hour', Number(value) || 2)} /></View><Pressable disabled={saving} onPress={() => void save()} style={[styles.button, saving && styles.disabled]}>{saving ? <ActivityIndicator color={colors.white} /> : <Text style={styles.buttonText}>Save platform settings</Text>}</Pressable>{notice ? <Text style={styles.notice}>{notice}</Text> : null}</View> : null}
    <View style={styles.audit}><SectionHeading title="Recent changes" />{data?.changes.slice(0, 12).map((change) => <Text key={change.id} style={styles.auditLine}>{change.key} · {change.admin ?? 'Admin'} · {change.created_at ?? ''}</Text>)}</View>
  </AppPage>;
}

function Field({ label, value, onChange, keyboardType = 'default' }: { label: string; value: string; onChange: (value: string) => void; keyboardType?: 'default' | 'decimal-pad' | 'number-pad' }) { return <View style={styles.field}><Text style={styles.label}>{label}</Text><TextInput value={value} onChangeText={onChange} keyboardType={keyboardType} style={styles.input} /></View>; }
const styles = StyleSheet.create({ form: { gap: 10, padding: 14, borderWidth: 1, borderColor: colors.line, borderRadius: 16, backgroundColor: colors.white }, field: { flex: 1, gap: 5 }, label: { color: colors.ink, fontSize: 9, fontWeight: '800' }, input: { minHeight: 40, borderWidth: 1, borderColor: colors.line, borderRadius: 9, paddingHorizontal: 10, color: colors.ink, fontSize: 10 }, switchRow: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between' }, two: { flexDirection: 'row', gap: 8 }, button: { minHeight: 43, alignItems: 'center', justifyContent: 'center', borderRadius: 10, backgroundColor: colors.blue }, buttonText: { color: colors.white, fontSize: 10, fontWeight: '900' }, disabled: { opacity: .6 }, notice: { color: colors.green, fontSize: 10 }, audit: { gap: 8, padding: 14, borderWidth: 1, borderColor: colors.line, borderRadius: 16, backgroundColor: colors.white }, auditLine: { color: colors.muted, fontSize: 9 } });
