import { PropsWithChildren } from 'react';
import { ActivityIndicator, Pressable, SafeAreaView, ScrollView, StyleSheet, TextInputProps, View } from 'react-native';
import { LocalizedText as Text, LocalizedTextInput as TextInput } from '@/localized-text';
import { LanguageSelector } from '@/language-selector';
import { Image } from 'expo-image';

import { colors, radius, shadow, spacing } from '@/theme/tokens';

export function AuthPage({ title, subtitle, children }: PropsWithChildren<{ title: string; subtitle: string }>) {
  return (
    <SafeAreaView style={styles.safe}>
      <ScrollView contentContainerStyle={styles.scroll} keyboardShouldPersistTaps="handled">
        <View style={styles.brandRow}>
          <Image source={require('@/assets/images/localpro-mark.png')} style={styles.logo} contentFit="contain" />
          <View><Text style={styles.brand}>Local<Text style={styles.brandAccent}>Pro</Text></Text><Text style={styles.tagline}>TRUSTED LOCAL SERVICES</Text></View>
        </View>
        <LanguageSelector />
        <View style={styles.card}>
          <Text style={styles.eyebrow}>YOUR LOCALPRO ACCOUNT</Text>
          <Text style={styles.title}>{title}</Text>
          <Text style={styles.subtitle}>{subtitle}</Text>
          {children}
        </View>
        <Text style={styles.privacy}>Your account is protected. LocalPro will never ask for your password by email.</Text>
      </ScrollView>
    </SafeAreaView>
  );
}

export function AuthField({ label, style, ...props }: TextInputProps & { label: string }) {
  return (
    <View style={styles.fieldWrap}>
      <Text style={styles.label}>{label}</Text>
      <TextInput {...props} style={[styles.input, style]} placeholderTextColor="#8997ae" autoCapitalize={props.keyboardType === 'email-address' ? 'none' : props.autoCapitalize ?? 'sentences'} />
    </View>
  );
}

export function AuthButton({ label, busy, disabled = false, onPress }: { label: string; busy: boolean; disabled?: boolean; onPress: () => void }) {
  return (
    <Pressable onPress={onPress} disabled={busy || disabled} style={({ pressed }) => [styles.button, pressed && styles.buttonPressed, (busy || disabled) && styles.buttonBusy]} accessibilityRole="button">
      {busy ? <ActivityIndicator color={colors.white} /> : <Text style={styles.buttonText}>{label}</Text>}
    </Pressable>
  );
}

export function AuthMessage({ message, error = false }: { message: string; error?: boolean }) {
  if (!message) return null;
  return <View style={[styles.notice, error ? styles.noticeError : styles.noticeSuccess]}><Text style={[styles.noticeText, error && styles.noticeErrorText]}>{message}</Text></View>;
}

export function AuthLink({ label, onPress }: { label: string; onPress: () => void }) {
  return <Pressable onPress={onPress} accessibilityRole="button"><Text style={styles.link}>{label}</Text></Pressable>;
}

const styles = StyleSheet.create({
  safe: { flex: 1, backgroundColor: '#edf4ff' },
  scroll: { flexGrow: 1, width: '100%', maxWidth: 560, alignSelf: 'center', padding: spacing.md, justifyContent: 'center' },
  brandRow: { flexDirection: 'row', alignItems: 'center', gap: 10, marginBottom: 18, paddingHorizontal: 4 },
  logo: { width: 48, height: 48, borderRadius: 15, backgroundColor: colors.white },
  brand: { color: colors.ink, fontSize: 25, fontWeight: '900', letterSpacing: -.8 },
  brandAccent: { color: colors.orange },
  tagline: { color: colors.muted, fontSize: 8, fontWeight: '800', letterSpacing: 1.5, marginTop: 1 },
  card: { padding: spacing.lg, borderRadius: radius.lg, backgroundColor: colors.white, borderWidth: 1, borderColor: '#dce7f7', ...shadow.card },
  eyebrow: { color: colors.blue, fontSize: 9, letterSpacing: 1.4, fontWeight: '900' },
  title: { color: colors.ink, fontSize: 28, lineHeight: 34, fontWeight: '900', letterSpacing: -.7, marginTop: 7 },
  subtitle: { color: colors.muted, fontSize: 13, lineHeight: 19, marginTop: 4, marginBottom: 17 },
  fieldWrap: { marginTop: 11 },
  label: { color: colors.ink, fontSize: 12, fontWeight: '800', marginBottom: 6 },
  input: { minHeight: 48, borderWidth: 1, borderColor: '#d7e2f1', borderRadius: 12, paddingHorizontal: 13, backgroundColor: '#fbfdff', color: colors.ink, fontSize: 14 },
  button: { minHeight: 49, alignItems: 'center', justifyContent: 'center', borderRadius: 13, marginTop: 17, backgroundColor: colors.blue, ...shadow.card },
  buttonPressed: { opacity: .86, transform: [{ scale: .99 }] },
  buttonBusy: { opacity: .7 },
  buttonText: { color: colors.white, fontSize: 14, fontWeight: '900' },
  notice: { padding: 11, borderRadius: 11, marginTop: 10, borderWidth: 1 },
  noticeSuccess: { backgroundColor: '#ebf9f1', borderColor: '#cceedd' },
  noticeError: { backgroundColor: '#fff1ef', borderColor: '#ffd8d4' },
  noticeText: { color: '#187548', fontSize: 12, lineHeight: 17 },
  noticeErrorText: { color: '#a12b20' },
  link: { color: colors.blue, fontSize: 12, fontWeight: '800', textAlign: 'center', paddingVertical: 13 },
  privacy: { color: colors.muted, textAlign: 'center', fontSize: 10, lineHeight: 15, marginTop: 7, paddingHorizontal: 14 },
});
