import { useState } from 'react';
import { ActivityIndicator, Pressable, StyleSheet, View } from 'react-native';
import { LocalizedText as Text, LocalizedTextInput as TextInput } from '@/localized-text';
import { useLanguage } from '@/language-context';

import { AppPage } from '@/components/app-page';
import { useAuth } from '@/features/auth/auth-context';
import { apiRequest, ApiError } from '@/services/api/client';
import { colors } from '@/theme/tokens';

export default function SecurityScreen() {
  const { token } = useAuth();
  const [currentPassword, setCurrentPassword] = useState('');
  const [password, setPassword] = useState('');
  const [confirmation, setConfirmation] = useState('');
  const [busy, setBusy] = useState(false);
  const [notice, setNotice] = useState('');
  const [failed, setFailed] = useState(false);

  const save = async () => {
    setNotice('');
    setFailed(false);
    if (!token) return;
    if (password.length < 8) { setNotice('Choose a password with at least 8 characters.'); setFailed(true); return; }
    if (password !== confirmation) { setNotice('The new passwords do not match.'); setFailed(true); return; }
    setBusy(true);
    try {
      const result = await apiRequest<{ message: string }>('/api/mobile/auth/password', {
        method: 'PATCH',
        body: JSON.stringify({ current_password: currentPassword, password, password_confirmation: confirmation }),
      }, token);
      setCurrentPassword(''); setPassword(''); setConfirmation(''); setNotice(result.message);
    } catch (cause) {
      const validation = cause instanceof ApiError ? Object.values(cause.errors).flat()[0] : undefined;
      setNotice(validation ?? (cause instanceof Error ? cause.message : 'Password could not be changed.'));
      setFailed(true);
    } finally { setBusy(false); }
  };

  return <AppPage title="Password & security" subtitle="Change your sign-in password. A successful change signs out your other mobile sessions.">
    <View style={styles.securityCard}>
      <View style={styles.icon}><Text style={styles.iconText}>?</Text></View>
      <Text style={styles.cardTitle}>Keep your account secure</Text>
      <Text style={styles.cardCopy}>Use a password you do not use for another account. Your current session stays signed in after the update.</Text>
      <PasswordField label="Current password" value={currentPassword} onChangeText={setCurrentPassword} placeholder="Enter current password" />
      <PasswordField label="New password" value={password} onChangeText={setPassword} placeholder="At least 8 characters" />
      <PasswordField label="Confirm new password" value={confirmation} onChangeText={setConfirmation} placeholder="Enter the new password again" />
      {notice ? <Text accessibilityRole="alert" style={[styles.notice, failed && styles.noticeError]}>{notice}</Text> : null}
      <Pressable accessibilityRole="button" disabled={busy || !currentPassword || !password || !confirmation} onPress={() => void save()} style={[styles.saveButton, (busy || !currentPassword || !password || !confirmation) && styles.disabled]}>
        {busy ? <ActivityIndicator color={colors.white} /> : <Text style={styles.saveText}>Update password</Text>}
      </Pressable>
    </View>
  </AppPage>;
}

function PasswordField({ label, ...props }: { label: string } & React.ComponentProps<typeof TextInput>) {
  const { t } = useLanguage();
  const [visible, setVisible] = useState(false);
  return <View style={styles.field}>
    <Text style={styles.label}>{label}</Text>
    <View style={styles.inputRow}>
      <TextInput {...props} secureTextEntry={!visible} autoCapitalize="none" autoCorrect={false} textContentType="password" placeholderTextColor={colors.muted} style={styles.input} />
      <Pressable accessibilityRole="button" accessibilityLabel={t(visible ? 'Hide password' : 'Show password')} onPress={() => setVisible((value) => !value)} style={styles.visibility}><Text style={styles.visibilityText}>{visible ? 'Hide' : 'Show'}</Text></Pressable>
    </View>
  </View>;
}

const styles = StyleSheet.create({
  securityCard: { gap: 11, padding: 16, borderRadius: 20, borderWidth: 1, borderColor: colors.line, backgroundColor: colors.white },
  icon: { width: 43, height: 43, alignItems: 'center', justifyContent: 'center', borderRadius: 15, backgroundColor: '#e5f7ef' },
  iconText: { color: colors.green, fontSize: 20, fontWeight: '900' },
  cardTitle: { color: colors.ink, fontSize: 16, fontWeight: '900' },
  cardCopy: { color: colors.muted, fontSize: 10, lineHeight: 16, marginBottom: 3 },
  field: { gap: 5 }, label: { color: colors.ink, fontSize: 10, fontWeight: '800' },
  inputRow: { minHeight: 45, flexDirection: 'row', alignItems: 'center', borderWidth: 1, borderColor: colors.line, borderRadius: 12, backgroundColor: '#fbfcfe' },
  input: { flex: 1, minWidth: 0, paddingHorizontal: 11, paddingVertical: 10, color: colors.ink, fontSize: 11 },
  visibility: { paddingHorizontal: 11, paddingVertical: 10 }, visibilityText: { color: colors.blue, fontSize: 9, fontWeight: '900' },
  notice: { padding: 10, borderRadius: 10, color: '#176b49', backgroundColor: '#e9f8f0', fontSize: 9, lineHeight: 14 },
  noticeError: { color: '#a12b20', backgroundColor: '#fff1ef' },
  saveButton: { minHeight: 44, alignItems: 'center', justifyContent: 'center', borderRadius: 12, backgroundColor: colors.blue },
  disabled: { opacity: .55 }, saveText: { color: colors.white, fontSize: 10, fontWeight: '900' },
});
