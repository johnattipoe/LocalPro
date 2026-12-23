import { useEffect, useMemo, useState } from 'react';
import { ActivityIndicator, Pressable, ScrollView, StyleSheet, View } from 'react-native';
import { LocalizedText as Text, LocalizedTextInput as TextInput } from '@/localized-text';
import { useLanguage } from '@/language-context';
import { useLocalSearchParams, useRouter } from 'expo-router';

import { AppPage } from '@/components/app-page';
import { useAuth } from '@/features/auth/auth-context';
import { useApiData } from '@/features/shared/use-api-data';
import { usePlatformConfig } from '@/features/shared/use-platform-config';
import { ApiError, apiRequest } from '@/services/api/client';
import { colors, radius } from '@/theme/tokens';

type Categories = { categories: { id: number; name: string }[] };

function availableSlotsForDay(day: string, today: string | undefined, slots: string[]) {
  if (!day || day !== today) return slots;
  const now = new Date();
  const currentMinutes = now.getHours() * 60 + now.getMinutes();
  return slots.filter((time) => {
    const [hours, minutes] = time.split(':').map(Number);
    return hours * 60 + minutes > currentMinutes;
  });
}

const timeSlots = ['09:00', '12:00', '15:00', '18:00'];

export default function NewRequestScreen() {
  const { t } = useLanguage();
  const router = useRouter();
  const params = useLocalSearchParams<{ providerId: string; name?: string; profession?: string }>();
  const providerId = Array.isArray(params.providerId) ? params.providerId[0] : params.providerId;
  const providerName = Array.isArray(params.name) ? params.name[0] : params.name ?? 'LocalPro professional';
  const profession = Array.isArray(params.profession) ? params.profession[0] : params.profession ?? '';
  const { user, token } = useAuth();
  const { config, error: configError } = usePlatformConfig();
  const { data, loading: categoriesLoading, error: categoriesError, reload: reloadCategories } = useApiData<Categories>('/api/mobile/customer/services');
  const selectedCategory = data?.categories.find((item) => item.name.toLowerCase() === profession.toLowerCase());
  const days = useMemo(() => {
    const today = new Date();
    today.setHours(0, 0, 0, 0);
    return Array.from({ length: 7 }, (_, index) => {
      const date = new Date(today);
      date.setDate(today.getDate() + index);
      const key = `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
      return { key, label: index === 0 ? 'Today' : index === 1 ? 'Tomorrow' : date.toLocaleDateString(undefined, { weekday: 'short' }), dateLabel: date.toLocaleDateString(undefined, { month: 'short', day: 'numeric' }) };
    });
  }, []);
  const [description, setDescription] = useState('');
  const [address, setAddress] = useState('');
  const [city, setCity] = useState(user?.city ?? 'Ho');
  const [preferredDay, setPreferredDay] = useState('');
  const [preferredTime, setPreferredTime] = useState('09:00');
  const availableTimeSlots = useMemo(() => availableSlotsForDay(preferredDay, days[0]?.key, timeSlots), [preferredDay, days]);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');

  useEffect(() => {
    if (!config?.cities.length) return;
    // eslint-disable-next-line react-hooks/set-state-in-effect -- Keep the selected city valid after platform config loads.
    if (!config.cities.includes(city)) setCity(config.cities[0]);
  }, [config, city]);

  const submit = async () => {
    if (!token) { router.replace('/login'); return; }
    if (!config || configError || !config.cities.includes(city)) { setError('Service area settings are unavailable. Refresh and try again.'); return; }
    if (!Number.isInteger(Number(providerId)) || Number(providerId) <= 0) { setError('This professional could not be identified. Return to the services list and try again.'); return; }
    if (!selectedCategory) { setError('The service category is not available yet. Refresh the category list or try again later.'); return; }
    if (description.trim().length < 10) { setError('Describe what you need in at least 10 characters.'); return; }
    if (preferredDay && (!availableTimeSlots.length || !availableTimeSlots.includes(preferredTime))) { setError('Choose an available time for your preferred day.'); return; }
    setBusy(true); setError('');
    try {
      const preferredAt = preferredDay
        ? (() => {
            const [year, month, day] = preferredDay.split('-').map(Number);
            const [hours, minutes] = preferredTime.split(':').map(Number);
            return new Date(year, month - 1, day, hours, minutes).toISOString();
          })()
        : null;
      await apiRequest('/api/mobile/customer/requests', {
        method: 'POST', body: JSON.stringify({ provider_profile_id: Number(providerId), service_category_id: selectedCategory.id, description: description.trim(), city, address: address.trim() || null, preferred_at: preferredAt }),
      }, token);
      router.replace('/(tabs)/requests');
    } catch (cause) {
      const first = cause instanceof ApiError ? Object.values(cause.errors).flat()[0] : undefined;
      setError(first ?? (cause instanceof Error ? cause.message : 'Your request could not be sent.'));
    } finally { setBusy(false); }
  };

  return <AppPage title="Request a service" subtitle={`${t('Send a request to')} ${providerName}.`} onRefresh={reloadCategories}>
    <View style={styles.form}>
      {categoriesLoading ? <View style={styles.categoryNotice}><ActivityIndicator size="small" color={colors.blue} /><Text style={styles.helper}>Loading service categories…</Text></View> : null}
      {categoriesError ? <Pressable onPress={() => void reloadCategories()} style={styles.categoryError}><Text style={styles.error}>Could not load service categories. Tap to retry.</Text></Pressable> : null}
      {!categoriesLoading && !categoriesError && !selectedCategory ? <Text style={styles.error}>No active service category matches {profession || 'this professional’s service'}.</Text> : null}
      <Text style={styles.label}>What do you need done?</Text><TextInput value={description} onChangeText={setDescription} multiline placeholder="Describe the job, what is wrong, and any useful details" placeholderTextColor={colors.muted} style={styles.multiline} />
      <Text style={styles.label}>Your city</Text>{configError ? <Text style={styles.error}>Could not load service areas: {configError}</Text> : null}<View style={styles.cities}>{(config?.cities ?? []).map((item) => <Pressable key={item} onPress={() => setCity(item)} style={[styles.city, city === item && styles.selectedCity]}><Text style={[styles.cityText, city === item && styles.selectedCityText]}>{item}</Text></Pressable>)}</View>
      <Text style={styles.label}>Preferred day (optional)</Text>
      <Text style={styles.helper}>Choose a time that suits you. The professional will confirm the appointment.</Text>
      <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={styles.options}>
        <Pressable onPress={() => setPreferredDay('')} style={[styles.option, !preferredDay && styles.selectedOption]}><Text style={[styles.optionText, !preferredDay && styles.selectedOptionText]}>No preference</Text></Pressable>
        {days.map((day) => <Pressable key={day.key} onPress={() => { setPreferredDay(day.key); setPreferredTime(availableSlotsForDay(day.key, days[0]?.key, timeSlots)[0] ?? ''); }} style={[styles.option, preferredDay === day.key && styles.selectedOption]}><Text style={[styles.optionText, preferredDay === day.key && styles.selectedOptionText]}>{day.label}{'\n'}{day.dateLabel}</Text></Pressable>)}
      </ScrollView>
      {preferredDay ? <>
        <Text style={styles.label}>Preferred time</Text>
        <View style={styles.times}>{availableTimeSlots.map((time) => <Pressable key={time} onPress={() => setPreferredTime(time)} style={[styles.timeOption, preferredTime === time && styles.selectedOption]}><Text style={[styles.optionText, preferredTime === time && styles.selectedOptionText]}>{time}</Text></Pressable>)}</View>
      </> : null}
      <Text style={styles.label}>Address or directions (optional)</Text><TextInput value={address} onChangeText={setAddress} placeholder="Neighbourhood, landmark, or directions" placeholderTextColor={colors.muted} style={styles.input} />
      {error ? <Text style={styles.error}>{error}</Text> : null}
      <Pressable disabled={busy || categoriesLoading || !!categoriesError || !selectedCategory || !config || !!configError} onPress={() => void submit()} style={[styles.submit, (busy || categoriesLoading || !!categoriesError || !selectedCategory || !config || !!configError) && styles.submitDisabled]}><Text style={styles.submitText}>{busy ? 'Sending…' : 'Send service request'}</Text></Pressable>
    </View>
  </AppPage>;
}

const styles = StyleSheet.create({
  form: { padding: 15, borderRadius: radius.md, backgroundColor: colors.white, borderWidth: 1, borderColor: colors.line },
  label: { color: colors.ink, fontSize: 12, fontWeight: '800', marginBottom: 7, marginTop: 12 },
  multiline: { minHeight: 125, textAlignVertical: 'top', padding: 12, borderWidth: 1, borderColor: colors.line, borderRadius: 12, color: colors.ink, fontSize: 13 },
  input: { minHeight: 46, paddingHorizontal: 12, borderWidth: 1, borderColor: colors.line, borderRadius: 12, color: colors.ink, fontSize: 13 },
  cities: { flexDirection: 'row', gap: 7 }, city: { paddingVertical: 8, paddingHorizontal: 12, borderRadius: 16, borderWidth: 1, borderColor: colors.line }, selectedCity: { backgroundColor: colors.blueSoft, borderColor: colors.blue }, cityText: { color: colors.muted, fontSize: 11, fontWeight: '700' }, selectedCityText: { color: colors.blue, fontWeight: '900' },
  helper: { color: colors.muted, fontSize: 10, lineHeight: 15, marginTop: -4 }, categoryNotice: { flexDirection: 'row', alignItems: 'center', gap: 8 }, categoryError: { padding: 8, borderRadius: 10, backgroundColor: '#fff1ef' }, options: { gap: 7, paddingRight: 12 }, option: { minWidth: 76, alignItems: 'center', justifyContent: 'center', paddingVertical: 9, paddingHorizontal: 10, borderRadius: 12, borderWidth: 1, borderColor: colors.line, backgroundColor: colors.white }, selectedOption: { borderColor: colors.blue, backgroundColor: colors.blueSoft }, optionText: { color: colors.muted, fontSize: 10, lineHeight: 15, fontWeight: '700', textAlign: 'center' }, selectedOptionText: { color: colors.blue, fontWeight: '900' }, times: { flexDirection: 'row', flexWrap: 'wrap', gap: 7 }, timeOption: { minWidth: 62, alignItems: 'center', paddingVertical: 9, paddingHorizontal: 11, borderRadius: 12, borderWidth: 1, borderColor: colors.line, backgroundColor: colors.white },
  submit: { alignItems: 'center', justifyContent: 'center', minHeight: 48, marginTop: 18, borderRadius: 12, backgroundColor: colors.blue }, submitDisabled: { opacity: .55 }, submitText: { color: colors.white, fontSize: 13, fontWeight: '900' }, error: { color: '#a12b20', fontSize: 11, marginTop: 10 },
});
