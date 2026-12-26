import { useState } from 'react';
import { ActivityIndicator, Pressable, StyleSheet, TextInput, View } from 'react-native';
import { AppPage } from '@/components/app-page';
import { SectionHeading } from '@/components/customer-ui';
import { LocalizedText as Text } from '@/localized-text';
import { useAuth } from '@/features/auth/auth-context';
import { useApiData } from '@/features/shared/use-api-data';
import { apiRequest } from '@/services/api/client';
import { colors } from '@/theme/tokens';

type Reply = { id: number; title: string; body: string; is_system: boolean };
type ReplyList = { replies: Reply[] };

export default function QuickRepliesScreen() {
  const { token } = useAuth();
  const { data, loading, error, reload } = useApiData<ReplyList>('/api/mobile/quick-replies');
  const [title, setTitle] = useState(''); const [body, setBody] = useState(''); const [busy, setBusy] = useState(false); const [notice, setNotice] = useState('');
  const create = async () => {
    if (!token || !title.trim() || !body.trim()) { setNotice('Add a title and message first.'); return; }
    setBusy(true); setNotice('');
    try { await apiRequest('/api/mobile/quick-replies', { method: 'POST', body: JSON.stringify({ title: title.trim(), body: body.trim() }) }, token); setTitle(''); setBody(''); setNotice('Saved quick reply.'); await reload(); }
    catch (cause) { setNotice(cause instanceof Error ? cause.message : 'Could not save this reply.'); }
    finally { setBusy(false); }
  };
  return <AppPage title="Quick replies" subtitle="Save reusable messages for customer conversations." loading={loading && !data} error={error} onRefresh={reload}>
    <View style={styles.card}><SectionHeading title="Create a reply" /><TextInput style={styles.input} value={title} onChangeText={setTitle} placeholder="Short title" maxLength={120} /><TextInput style={[styles.input, styles.multiline]} value={body} onChangeText={setBody} placeholder="Message text" maxLength={1000} multiline /><Pressable disabled={busy} onPress={() => void create()} style={styles.button}>{busy ? <ActivityIndicator color={colors.white} /> : <Text style={styles.buttonText}>Save reply</Text>}</Pressable>{notice ? <Text style={styles.notice}>{notice}</Text> : null}</View>
    <View style={styles.list}><SectionHeading title="Saved replies" />{data?.replies.length ? data.replies.map((reply) => <View key={reply.id} style={styles.reply}><View style={styles.replyHeading}><Text style={styles.replyTitle}>{reply.title}</Text>{reply.is_system ? <Text style={styles.tag}>LocalPro</Text> : null}</View><Text style={styles.replyBody}>{reply.body}</Text></View>) : <Text style={styles.empty}>No quick replies yet.</Text>}</View>
  </AppPage>;
}

const styles = StyleSheet.create({ card: { padding: 15, gap: 10, borderWidth: 1, borderColor: colors.line, borderRadius: 17, backgroundColor: colors.white }, input: { minHeight: 42, borderWidth: 1, borderColor: colors.line, borderRadius: 10, paddingHorizontal: 11, color: colors.ink, fontSize: 11 }, multiline: { minHeight: 90, paddingVertical: 10, textAlignVertical: 'top' }, button: { minHeight: 42, alignItems: 'center', justifyContent: 'center', borderRadius: 10, backgroundColor: colors.green }, buttonText: { color: colors.white, fontSize: 11, fontWeight: '900' }, notice: { color: '#157449', fontSize: 10 }, list: { padding: 15, gap: 10, borderWidth: 1, borderColor: colors.line, borderRadius: 17, backgroundColor: colors.white }, reply: { padding: 12, gap: 6, borderRadius: 12, backgroundColor: '#f5f7fa' }, replyHeading: { flexDirection: 'row', alignItems: 'center', gap: 8 }, replyTitle: { flex: 1, color: colors.ink, fontSize: 11, fontWeight: '900' }, tag: { color: colors.green, fontSize: 8, fontWeight: '800' }, replyBody: { color: colors.muted, fontSize: 10, lineHeight: 15 }, empty: { color: colors.muted, fontSize: 10 } });
