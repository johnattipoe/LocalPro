import { useCallback, useEffect, useMemo, useState } from 'react';
import { ActivityIndicator, Pressable, StyleSheet, View } from 'react-native';
import { LocalizedText as Text, LocalizedTextInput as TextInput } from '@/localized-text';
import { useLanguage } from '@/language-context';
import { useFocusEffect, useRouter } from 'expo-router';

import { AppPage, EmptyState } from '@/components/app-page';
import { useApiData } from '@/features/shared/use-api-data';
import { useAuth } from '@/features/auth/auth-context';
import { apiRequest } from '@/services/api/client';
import { colors } from '@/theme/tokens';

type Conversation = { service_request_id: number; name: string; service: string; last_message: string; unread: number };
type ConversationsData = { conversations: Conversation[]; pagination: { current_page: number; last_page: number; total: number } };

export default function MessagesScreen() {
  const { t } = useLanguage();
  const router = useRouter();
  const { token } = useAuth();
  const [query, setQuery] = useState('');
  const { data, loading, error, reload } = useApiData<ConversationsData>('/api/mobile/messages');
  const [loadedConversations, setLoadedConversations] = useState<Conversation[]>([]);
  const [page, setPage] = useState(1); const [loadingMore, setLoadingMore] = useState(false); const [moreError, setMoreError] = useState('');
  useEffect(() => {
    if (!data) return;
    // eslint-disable-next-line react-hooks/set-state-in-effect -- Merge polling results with older pages already loaded by the user.
    setLoadedConversations(current => {
      const firstPageIds = new Set(data.conversations.map(item => item.service_request_id));
      return [...data.conversations, ...current.filter(item => !firstPageIds.has(item.service_request_id))];
    });
    setMoreError('');
  }, [data]);
  const loadMore = async () => {
    if (!token || !data || loadingMore || page >= data.pagination.last_page) return;
    setLoadingMore(true); setMoreError('');
    try {
      const result = await apiRequest<ConversationsData>(`/api/mobile/messages?page=${page + 1}`, {}, token);
      setLoadedConversations(current => { const ids = new Set(current.map(item => item.service_request_id)); return [...current, ...result.conversations.filter(item => !ids.has(item.service_request_id))]; });
      setPage(result.pagination.current_page);
    } catch (cause) { setMoreError(cause instanceof Error ? cause.message : 'Could not load more conversations.'); }
    finally { setLoadingMore(false); }
  };
  useFocusEffect(useCallback(() => {
    const timer = setInterval(() => { void reload(); }, 15000);
    return () => clearInterval(timer);
  }, [reload]));
  const conversations = useMemo(() => loadedConversations.filter((conversation) => `${conversation.name} ${conversation.service} ${conversation.last_message}`.toLowerCase().includes(query.toLowerCase())), [loadedConversations, query]);
  const unreadTotal = loadedConversations.reduce((sum, conversation) => sum + conversation.unread, 0);
  return <AppPage title="Your conversations" subtitle="Talk directly with the people involved in your service requests." loading={loading && !data} error={error} onRefresh={reload}>
    <View style={styles.hero}><View style={styles.heroIcon}><Text style={styles.heroGlyph}>✉</Text></View><View style={styles.heroCopy}><Text style={styles.heroTitle}>{unreadTotal ? `${unreadTotal} ${t(unreadTotal === 1 ? 'unread message' : 'unread messages')}` : t('Your LocalPro inbox')}</Text><Text style={styles.heroBody}>Request details and messages stay together in a private conversation.</Text></View></View>
    <View style={styles.search}><Text style={styles.searchGlyph}>⌕</Text><TextInput value={query} onChangeText={setQuery} placeholder="Search conversations" placeholderTextColor={colors.muted} style={styles.input} /></View>
    <View style={styles.section}><Text style={styles.sectionTitle}>Recent chats</Text><Pressable onPress={reload}><Text style={styles.refreshText}>Refresh</Text></Pressable></View>
    {!loading && !conversations.length ? <EmptyState>{query ? 'No conversations match that search.' : 'When a professional replies to one of your requests, your conversation will appear here.'}</EmptyState> : null}
    {data && page < data.pagination.last_page ? <Pressable disabled={loadingMore} onPress={() => void loadMore()} style={{ minHeight: 40, alignItems: 'center', justifyContent: 'center', borderRadius: 12, borderWidth: 1, borderColor: colors.line, backgroundColor: colors.white }}>{loadingMore ? <ActivityIndicator color={colors.blue} /> : <Text style={{ color: colors.blue, fontSize: 10, fontWeight: '900' }}>Load older conversations</Text>}</Pressable> : null}
    {moreError ? <Text style={{ color: '#a12b20', fontSize: 10, textAlign: 'center' }}>{moreError}</Text> : null}
    {conversations.map((conversation) => <Pressable key={conversation.service_request_id} onPress={() => router.push({ pathname: '/messages/[requestId]', params: { requestId: String(conversation.service_request_id) } })} style={({ pressed }) => [styles.conversation, pressed && styles.pressed]}>
      <View style={styles.avatar}><Text style={styles.initial}>{conversation.name.charAt(0).toUpperCase()}</Text></View><View style={styles.conversationBody}><View style={styles.nameRow}><Text style={styles.name} numberOfLines={1}>{conversation.name}</Text><Text style={styles.service}>{conversation.service}</Text></View><Text style={styles.preview} numberOfLines={2}>{conversation.last_message || 'Start the conversation about this request.'}</Text></View>{conversation.unread > 0 ? <View style={styles.unread}><Text style={styles.unreadText}>{conversation.unread}</Text></View> : <Text style={styles.chevron}>›</Text>}
    </Pressable>)}
    <Text style={styles.privacy}>🔒 Only the customer and the assigned professional can access each request conversation.</Text>
  </AppPage>;
}

const styles = StyleSheet.create({
  hero: { flexDirection: 'row', alignItems: 'center', gap: 12, padding: 15, borderRadius: 18, backgroundColor: '#eaf1ff' }, heroIcon: { width: 43, height: 43, borderRadius: 15, alignItems: 'center', justifyContent: 'center', backgroundColor: colors.white }, heroGlyph: { color: colors.blue, fontSize: 20 }, heroCopy: { flex: 1 }, heroTitle: { color: colors.ink, fontSize: 13, fontWeight: '900' }, heroBody: { color: colors.muted, fontSize: 10, lineHeight: 15, marginTop: 3 }, search: { flexDirection: 'row', alignItems: 'center', gap: 8, paddingHorizontal: 12, height: 45, borderRadius: 13, borderWidth: 1, borderColor: colors.line, backgroundColor: colors.white }, searchGlyph: { color: colors.blue, fontSize: 21 }, input: { flex: 1, color: colors.ink, fontSize: 11 }, section: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' }, sectionTitle: { color: colors.ink, fontSize: 16, fontWeight: '900' }, refreshText: { color: colors.blue, fontSize: 10, fontWeight: '800' },
  conversation: { flexDirection: 'row', alignItems: 'center', gap: 10, padding: 12, borderWidth: 1, borderColor: colors.line, borderRadius: 16, backgroundColor: colors.white }, pressed: { opacity: .78 }, avatar: { width: 43, height: 43, borderRadius: 15, alignItems: 'center', justifyContent: 'center', backgroundColor: '#eaf1ff' }, initial: { color: colors.blue, fontSize: 15, fontWeight: '900' }, conversationBody: { flex: 1, minWidth: 0 }, nameRow: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', gap: 6 }, name: { flexShrink: 1, color: colors.ink, fontSize: 11, fontWeight: '900' }, service: { color: colors.blue, fontSize: 8, fontWeight: '800' }, preview: { color: colors.muted, fontSize: 10, lineHeight: 14, marginTop: 5 }, unread: { minWidth: 20, height: 20, paddingHorizontal: 5, borderRadius: 10, alignItems: 'center', justifyContent: 'center', backgroundColor: colors.blue }, unreadText: { color: colors.white, fontSize: 9, fontWeight: '900' }, chevron: { color: colors.muted, fontSize: 23 }, privacy: { color: colors.muted, fontSize: 9, lineHeight: 14, textAlign: 'center', paddingHorizontal: 14 },
});
