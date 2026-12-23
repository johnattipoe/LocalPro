import { useEffect, useMemo, useState } from 'react';
import { ActivityIndicator, Modal, Pressable, StyleSheet, View } from 'react-native';
import { LocalizedText as Text, LocalizedTextInput as TextInput } from '@/localized-text';

import { AppPage, EmptyState } from '@/components/app-page';
import { FilterPill, SectionHeading } from '@/components/customer-ui';
import { useAuth } from '@/features/auth/auth-context';
import { useApiData } from '@/features/shared/use-api-data';
import { ApiError, apiRequest } from '@/services/api/client';
import { colors } from '@/theme/tokens';

type Service = { id: number; title: string; description: string | null; category: string | null; price: number | null; pricing_type: string; is_active: boolean };
type ServicesData = { services: Service[]; categories: { id: number; name: string }[] };
type Pricing = 'quote' | 'fixed' | 'hourly' | 'range';
const parseServicePrice = (pricing: Pricing, raw: string): number | null | undefined => {
  if (pricing === 'quote') return null;
  if (!raw.trim()) return undefined;
  const amount = Number(raw);
  return Number.isFinite(amount) && amount >= 0 && amount <= 999999 ? amount : undefined;
};

export default function ProviderServicesScreen() {
  const { token, user } = useAuth();
  const { data, loading, error, reload } = useApiData<ServicesData>('/api/mobile/provider/services');
  const [title, setTitle] = useState(''); const [description, setDescription] = useState(''); const [price, setPrice] = useState(''); const [pricing, setPricing] = useState<Pricing>('quote');
  const [selectedCategory, setSelectedCategory] = useState<number | null>(null);
  const [search, setSearch] = useState('');
  const [busy, setBusy] = useState(false); const [busyService, setBusyService] = useState<number | null>(null); const [feedback, setFeedback] = useState('');
  const [editTarget, setEditTarget] = useState<Service | null>(null); const [editTitle, setEditTitle] = useState(''); const [editDescription, setEditDescription] = useState(''); const [editPrice, setEditPrice] = useState(''); const [editPricing, setEditPricing] = useState<Pricing>('quote');
  const professionCategory = data?.categories.find((category) => category.name.toLowerCase() === user?.profession?.toLowerCase());
  // eslint-disable-next-line react-hooks/set-state-in-effect -- Choose the provider profession category after categories load.
  useEffect(() => { if (professionCategory && selectedCategory == null) setSelectedCategory(professionCategory.id); }, [professionCategory, selectedCategory]);
  const visibleServices = useMemo(() => (data?.services ?? []).filter((service) => `${service.title} ${service.description ?? ''}`.toLowerCase().includes(search.toLowerCase())), [data?.services, search]);

  const addService = async () => {
    if (!token || !selectedCategory || !title.trim()) { setFeedback('Enter a service name to continue.'); return; }
    const servicePrice = parseServicePrice(pricing, price);
    if (servicePrice === undefined) { setFeedback('Enter a price from GH₵ 0 to GH₵ 999,999, or choose “Quote first”.'); return; }
    setBusy(true); setFeedback('');
    try {
      await apiRequest('/api/mobile/provider/services', { method: 'POST', body: JSON.stringify({ service_category_id: selectedCategory, title: title.trim(), description: description.trim() || null, pricing_type: pricing, price: servicePrice }) }, token);
      setTitle(''); setDescription(''); setPrice(''); setPricing('quote'); await reload(); setFeedback('Your new service is live in your listings.');
    } catch (cause) { setFeedback(cause instanceof ApiError ? Object.values(cause.errors).flat()[0] ?? cause.message : cause instanceof Error ? cause.message : 'The service could not be added.'); }
    finally { setBusy(false); }
  };

  const toggle = async (service: Service) => {
    if (!token) return;
    setBusyService(service.id); setFeedback('');
    try { await apiRequest(`/api/mobile/provider/services/${service.id}`, { method: 'PATCH', body: JSON.stringify({ is_active: !service.is_active }) }, token); await reload(); }
    catch (cause) { setFeedback(cause instanceof Error ? cause.message : 'The service could not be updated.'); }
    finally { setBusyService(null); }
  };

  const startEdit = (service: Service) => { setEditTarget(service); setEditTitle(service.title); setEditDescription(service.description ?? ''); setEditPrice(service.price == null ? '' : String(service.price)); setEditPricing(service.pricing_type as Pricing); };
  const saveEdit = async () => {
    if (!token || !editTarget || !editTitle.trim()) return;
    const servicePrice = parseServicePrice(editPricing, editPrice);
    if (servicePrice === undefined) { setFeedback('Enter a price from GH₵ 0 to GH₵ 999,999, or choose “Quote”.'); return; }
    setBusy(true); setFeedback('');
    try {
      await apiRequest(`/api/mobile/provider/services/${editTarget.id}`, { method: 'PUT', body: JSON.stringify({ title: editTitle.trim(), description: editDescription.trim() || null, pricing_type: editPricing, price: servicePrice }) }, token);
      setEditTarget(null); await reload(); setFeedback('Service details saved.');
    } catch (cause) { setFeedback(cause instanceof ApiError ? Object.values(cause.errors).flat()[0] ?? cause.message : cause instanceof Error ? cause.message : 'Could not save this service.'); }
    finally { setBusy(false); }
  };

  return <>
    <AppPage title="Your service menu" subtitle="Keep your listings clear, current and easy for customers to understand." loading={loading && !data} error={error} onRefresh={reload}>
      <View style={styles.cover}><Text style={styles.coverEyebrow}>YOUR BUSINESS, FRONT AND CENTRE</Text><Text style={styles.coverTitle}>{data?.services.length ?? 0} listed services</Text><Text style={styles.coverText}>{data?.services.filter((service) => service.is_active).length ?? 0} are visible to customers. Make each listing specific and helpful.</Text></View>
      <View style={styles.addPanel}><View style={styles.panelHeading}><View><Text style={styles.panelTitle}>Add a service</Text><Text style={styles.panelSub}>{professionCategory?.name ?? user?.profession ?? 'Your registered profession'}</Text></View><View style={styles.addIcon}><Text style={styles.addGlyph}>＋</Text></View></View>
        {!professionCategory ? <Text style={styles.notice}>Your profession category is unavailable. Ask an administrator to activate it before adding listings.</Text> : null}
        <TextInput value={title} onChangeText={setTitle} placeholder="Service name · e.g. Leak repair" placeholderTextColor={colors.muted} style={styles.input} />
        <TextInput value={description} onChangeText={setDescription} placeholder="What does this service include?" placeholderTextColor={colors.muted} multiline style={[styles.input, styles.multiline]} />
        <Text style={styles.label}>How do you charge?</Text><View style={styles.pills}>{([{ value: 'quote', label: 'Quote first' }, { value: 'fixed', label: 'Fixed' }, { value: 'hourly', label: 'Per hour' }, { value: 'range', label: 'Price range' }] as const).map((item) => <FilterPill key={item.value} label={item.label} selected={pricing === item.value} onPress={() => setPricing(item.value)} />)}</View>
        {pricing !== 'quote' ? <TextInput value={price} onChangeText={setPrice} keyboardType="decimal-pad" placeholder="Price in GH₵" placeholderTextColor={colors.muted} style={styles.input} /> : null}
        {feedback ? <Text style={styles.feedback}>{feedback}</Text> : null}
        <Pressable disabled={busy || !professionCategory} onPress={() => void addService()} style={styles.addButton}>{busy ? <ActivityIndicator color={colors.white} /> : <Text style={styles.addText}>＋  Add service listing</Text>}</Pressable>
      </View>
      <SectionHeading title="Manage listings" />
      <View style={styles.search}><Text style={styles.searchIcon}>⌕</Text><TextInput value={search} onChangeText={setSearch} placeholder="Search your services" placeholderTextColor={colors.muted} style={styles.searchInput} /></View>
      {!loading && !visibleServices.length ? <EmptyState>{data?.services.length ? 'No service matches your search.' : 'Your listings will appear here after you add your first service.'}</EmptyState> : null}
      {visibleServices.map((service) => <View key={service.id} style={styles.serviceCard}><View style={styles.serviceTop}><View style={[styles.serviceGlyphBox, service.is_active && styles.serviceGlyphActive]}><Text style={styles.serviceGlyph}>⚒</Text></View><View style={styles.serviceCopy}><Text style={styles.serviceTitle}>{service.title}</Text><Text style={styles.serviceCategory}>{service.category ?? user?.profession}</Text></View><View style={[styles.liveBadge, !service.is_active && styles.pausedBadge]}><View style={[styles.liveDot, !service.is_active && styles.pausedDot]} /><Text style={[styles.liveText, !service.is_active && styles.pausedText]}>{service.is_active ? 'Live' : 'Paused'}</Text></View></View>
        {service.description ? <Text style={styles.serviceDescription}>{service.description}</Text> : null}
        <View style={styles.serviceBottom}><Text style={styles.servicePrice}>{service.pricing_type === 'quote' ? 'Quote on request' : `${service.pricing_type === 'hourly' ? 'From ' : ''}GH₵ ${Number(service.price ?? 0).toFixed(2)}${service.pricing_type === 'hourly' ? ' / hour' : ''}`}</Text><Pressable onPress={() => startEdit(service)} style={styles.editButton}><Text style={styles.editText}>Edit</Text></Pressable><Pressable onPress={() => void toggle(service)} disabled={busyService === service.id} style={[styles.toggleButton, service.is_active && styles.pauseButton]}><Text style={[styles.toggleText, service.is_active && styles.pauseText]}>{busyService === service.id ? '...' : service.is_active ? 'Pause' : 'Activate'}</Text></Pressable></View>
      </View>)}
    </AppPage>
    <Modal visible={!!editTarget} transparent animationType="slide" onRequestClose={() => setEditTarget(null)}><View style={styles.shade}><View style={styles.editModal}><View style={styles.modalHeader}><View><Text style={styles.modalEyebrow}>SERVICE LISTING</Text><Text style={styles.modalTitle}>Update details</Text></View><Pressable onPress={() => setEditTarget(null)}><Text style={styles.close}>×</Text></Pressable></View><TextInput value={editTitle} onChangeText={setEditTitle} placeholder="Service name" placeholderTextColor={colors.muted} style={styles.input} /><TextInput value={editDescription} onChangeText={setEditDescription} placeholder="Description" placeholderTextColor={colors.muted} multiline style={[styles.input, styles.multiline]} /><Text style={styles.label}>Pricing style</Text><View style={styles.pills}>{(['quote', 'fixed', 'hourly', 'range'] as Pricing[]).map((item) => <FilterPill key={item} label={item === 'quote' ? 'Quote' : item} selected={editPricing === item} onPress={() => setEditPricing(item)} />)}</View>{editPricing !== 'quote' ? <TextInput value={editPrice} onChangeText={setEditPrice} keyboardType="decimal-pad" placeholder="Price in GH₵" placeholderTextColor={colors.muted} style={styles.input} /> : null}<Pressable disabled={busy} onPress={() => void saveEdit()} style={styles.addButton}>{busy ? <ActivityIndicator color={colors.white} /> : <Text style={styles.addText}>Save changes</Text>}</Pressable></View></View></Modal>
  </>;
}

const styles = StyleSheet.create({
  cover: { padding: 17, borderRadius: 19, backgroundColor: '#103f34' }, coverEyebrow: { color: '#a8dfcf', fontSize: 8, letterSpacing: 1.2, fontWeight: '900' }, coverTitle: { color: colors.white, fontSize: 22, fontWeight: '900', marginTop: 7 }, coverText: { color: '#d4ebe3', fontSize: 10, lineHeight: 15, marginTop: 5 }, addPanel: { gap: 10, padding: 14, borderRadius: 18, borderWidth: 1, borderColor: colors.line, backgroundColor: colors.white }, panelHeading: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between' }, panelTitle: { color: colors.ink, fontSize: 14, fontWeight: '900' }, panelSub: { color: colors.muted, fontSize: 9, marginTop: 3 }, addIcon: { width: 33, height: 33, borderRadius: 11, alignItems: 'center', justifyContent: 'center', backgroundColor: '#e6f7ef' }, addGlyph: { color: '#087b67', fontSize: 20, fontWeight: '700' }, input: { minHeight: 43, borderWidth: 1, borderColor: colors.line, borderRadius: 11, paddingHorizontal: 11, color: colors.ink, fontSize: 11 }, multiline: { minHeight: 68, textAlignVertical: 'top', paddingVertical: 10 }, label: { color: colors.ink, fontSize: 9, fontWeight: '900' }, pills: { flexDirection: 'row', flexWrap: 'wrap', gap: 6 }, notice: { color: '#a12b20', padding: 9, fontSize: 10, borderRadius: 10, backgroundColor: '#fff1ef' }, feedback: { color: '#087b67', fontSize: 10 }, addButton: { minHeight: 44, borderRadius: 11, backgroundColor: '#087b67', alignItems: 'center', justifyContent: 'center' }, addText: { color: colors.white, fontSize: 10, fontWeight: '900' }, search: { flexDirection: 'row', alignItems: 'center', gap: 8, paddingHorizontal: 11, height: 43, borderRadius: 12, borderWidth: 1, borderColor: colors.line, backgroundColor: colors.white }, searchIcon: { color: '#087b67', fontSize: 20 }, searchInput: { flex: 1, color: colors.ink, fontSize: 11 },
  serviceCard: { padding: 13, borderRadius: 17, borderWidth: 1, borderColor: colors.line, backgroundColor: colors.white, gap: 9 }, serviceTop: { flexDirection: 'row', alignItems: 'center', gap: 9 }, serviceGlyphBox: { width: 38, height: 38, borderRadius: 13, alignItems: 'center', justifyContent: 'center', backgroundColor: '#eff2f6' }, serviceGlyphActive: { backgroundColor: '#e6f7ef' }, serviceGlyph: { color: '#087b67', fontSize: 17 }, serviceCopy: { flex: 1 }, serviceTitle: { color: colors.ink, fontSize: 11, fontWeight: '900' }, serviceCategory: { color: colors.muted, fontSize: 8, marginTop: 3 }, liveBadge: { flexDirection: 'row', alignItems: 'center', gap: 5, paddingHorizontal: 8, paddingVertical: 5, borderRadius: 12, backgroundColor: '#e8f8ef' }, liveDot: { width: 6, height: 6, borderRadius: 3, backgroundColor: colors.green }, liveText: { color: '#147348', fontSize: 8, fontWeight: '900' }, pausedBadge: { backgroundColor: '#f0f2f5' }, pausedDot: { backgroundColor: '#8b96a7' }, pausedText: { color: colors.muted }, serviceDescription: { color: '#596980', fontSize: 9, lineHeight: 14 }, serviceBottom: { flexDirection: 'row', alignItems: 'center', gap: 7, paddingTop: 8, borderTopWidth: 1, borderTopColor: '#eef1f5' }, servicePrice: { flex: 1, color: colors.ink, fontSize: 9, fontWeight: '900' }, editButton: { paddingHorizontal: 9, paddingVertical: 7, borderRadius: 9, backgroundColor: '#edf4ff' }, editText: { color: colors.blue, fontSize: 9, fontWeight: '900' }, toggleButton: { paddingHorizontal: 9, paddingVertical: 7, borderRadius: 9, backgroundColor: '#e6f7ef' }, toggleText: { color: '#087b67', fontSize: 9, fontWeight: '900' }, pauseButton: { backgroundColor: '#fff1ef' }, pauseText: { color: '#a12b20' }, shade: { flex: 1, justifyContent: 'flex-end', backgroundColor: 'rgba(10,25,45,.48)' }, editModal: { padding: 20, paddingBottom: 32, borderTopLeftRadius: 23, borderTopRightRadius: 23, backgroundColor: colors.white, gap: 11 }, modalHeader: { flexDirection: 'row', justifyContent: 'space-between' }, modalEyebrow: { color: '#087b67', fontSize: 8, fontWeight: '900', letterSpacing: 1 }, modalTitle: { color: colors.ink, fontSize: 18, fontWeight: '900', marginTop: 4 }, close: { color: colors.muted, fontSize: 26 },
});
