import { useCallback, useEffect, useRef, useState } from 'react';
import type { ElementRef } from 'react';
import { ActivityIndicator, KeyboardAvoidingView, Platform, Pressable, ScrollView, StyleSheet, View } from 'react-native';
import { LocalizedText as Text, LocalizedTextInput as TextInput } from '@/localized-text';
import { formatLocaleTime, useLanguage } from '@/language-context';
import { SafeAreaView } from 'react-native-safe-area-context';
import { useFocusEffect, useLocalSearchParams, useRouter } from 'expo-router';

import { EmptyState } from '@/components/app-page';
import { useAuth } from '@/features/auth/auth-context';
import { useApiData } from '@/features/shared/use-api-data';
import { apiRequest } from '@/services/api/client';
import { colors } from '@/theme/tokens';

type Message = { id: number; sender_id: number; sender_name: string; body: string; created_at: string };
type ConversationData = { conversation: { name: string; service: string }; messages: Message[]; has_more_messages: boolean };
type QuickReplyList = { replies: { id: number; title: string; body: string; is_system: boolean }[] };

export default function ConversationScreen() {
  const params = useLocalSearchParams<{ requestId: string }>();
  const requestId = Array.isArray(params.requestId) ? params.requestId[0] : params.requestId;
  return <ConversationThread key={requestId} requestId={requestId} />;
}

function ConversationThread({ requestId }: { requestId: string }) {
  const { locale } = useLanguage();
  const router = useRouter();
  const { user, token } = useAuth();
  const { data, loading, error, reload } = useApiData<ConversationData>(`/api/mobile/messages/${requestId}`);
  const { data: quickReplyData } = useApiData<QuickReplyList>('/api/mobile/quick-replies');
  const [messages, setMessages] = useState<Message[]>([]);
  const [hasOlderMessages, setHasOlderMessages] = useState(false);
  const [loadingOlder, setLoadingOlder] = useState(false);
  const [olderError, setOlderError] = useState('');
  const olderPagesLoaded = useRef(false);
  const [body, setBody] = useState('');
  const [sending, setSending] = useState(false);
  const [sendError, setSendError] = useState('');
  const conversationScroll = useRef<ElementRef<typeof ScrollView>>(null);
  const nearBottom = useRef(true);

  useEffect(() => {
    if (!data) return;
    // eslint-disable-next-line react-hooks/set-state-in-effect -- Merge live refreshes into the existing chat history.
    setMessages(current => {
      const merged = new Map<number, Message>();
      [...current, ...data.messages].forEach(message => merged.set(message.id, message));
      return [...merged.values()].sort((a, b) => a.id - b.id);
    });
    if (!olderPagesLoaded.current) {
      setHasOlderMessages(data.has_more_messages);
    }
  }, [data]);

  const loadOlderMessages = async () => {
    if (!token || !messages.length || !hasOlderMessages || loadingOlder) return;
    setLoadingOlder(true); setOlderError('');
    try {
      const result = await apiRequest<ConversationData>(`/api/mobile/messages/${requestId}?before_id=${messages[0].id}`, {}, token);
      olderPagesLoaded.current = true;
      setMessages(current => {
        const merged = new Map<number, Message>();
        [...result.messages, ...current].forEach(message => merged.set(message.id, message));
        return [...merged.values()].sort((a, b) => a.id - b.id);
      });
      setHasOlderMessages(result.has_more_messages);
    } catch (cause) { setOlderError(cause instanceof Error ? cause.message : 'Could not load older messages.'); }
    finally { setLoadingOlder(false); }
  };

  useFocusEffect(useCallback(() => {
    const timer = setInterval(() => { void reload(); }, 10000);
    return () => clearInterval(timer);
  }, [reload]));

  const send = async () => {
    if (!token || !body.trim() || sending) return;
    setSending(true); setSendError('');
    try {
      await apiRequest(`/api/mobile/messages/${requestId}`, { method: 'POST', body: JSON.stringify({ body: body.trim() }) }, token);
      setBody(''); await reload();
    } catch (cause) { setSendError(cause instanceof Error ? cause.message : 'Message could not be sent.'); }
    finally { setSending(false); }
  };

  return <SafeAreaView style={styles.safe} edges={['top', 'bottom']}><KeyboardAvoidingView style={styles.fill} behavior={Platform.OS === 'ios' ? 'padding' : undefined}>
    <View style={styles.header}><Pressable onPress={() => router.back()} style={styles.back}><Text style={styles.backText}>‹</Text></Pressable><View style={styles.avatar}><Text style={styles.initial}>{(data?.conversation.name ?? 'L').charAt(0).toUpperCase()}</Text></View><View style={styles.headerCopy}><Text style={styles.name}>{data?.conversation.name ?? 'LocalPro conversation'}</Text><Text style={styles.service}>{data?.conversation.service ?? `Service request #${requestId}`}</Text></View><View style={styles.secure}><Text style={styles.secureGlyph}>✓</Text></View></View>
    <View style={styles.requestLabel}><Text style={styles.requestLabelText}>LOCALPRO REQUEST  #{requestId}</Text><Text style={styles.secureCaption}>Private conversation</Text></View>
    {loading && !data ? <View style={styles.center}><ActivityIndicator color={colors.blue} /></View> : error ? <View style={styles.center}><Text style={styles.error}>{error}</Text><Pressable onPress={reload}><Text style={styles.retry}>Try again</Text></Pressable></View> : <ScrollView ref={conversationScroll} style={styles.thread} contentContainerStyle={styles.threadContent} keyboardShouldPersistTaps="handled" maintainVisibleContentPosition={{ minIndexForVisible: 1 }} scrollEventThrottle={100} onScroll={({ nativeEvent }) => { const remaining = nativeEvent.contentSize.height - nativeEvent.layoutMeasurement.height - nativeEvent.contentOffset.y; nearBottom.current = remaining < 100; }} onContentSizeChange={() => { if (nearBottom.current) conversationScroll.current?.scrollToEnd({ animated: true }); }}>
      {hasOlderMessages ? <Pressable disabled={loadingOlder} onPress={() => void loadOlderMessages()} style={{ minHeight: 35, alignItems: 'center', justifyContent: 'center', borderRadius: 10, backgroundColor: colors.white, borderWidth: 1, borderColor: colors.line }}>{loadingOlder ? <ActivityIndicator color={colors.blue} size="small" /> : <Text style={{ color: colors.blue, fontSize: 9, fontWeight: '900' }}>Load older messages</Text>}</Pressable> : null}
      {olderError ? <Text style={styles.sendError}>{olderError}</Text> : null}
      {messages.slice(0, Math.max(0, messages.length - (data?.messages.length ?? 0))).map((message) => { const outgoing = message.sender_id === user?.id; return <View key={message.id} style={[styles.message, outgoing ? styles.outgoing : styles.incoming]}>{!outgoing ? <Text style={styles.messageAuthor}>{message.sender_name}</Text> : null}<Text style={[styles.messageBody, outgoing && styles.outgoingBody]}>{message.body}</Text><Text style={[styles.messageTime, outgoing && styles.outgoingTime]}>{formatLocaleTime(message.created_at, locale)}</Text></View>; })}
      {!data?.messages.length ? <EmptyState>Say hello and discuss the details of your service request here.</EmptyState> : null}
      {data?.messages.map((message) => { const outgoing = message.sender_id === user?.id; return <View key={message.id} style={[styles.message, outgoing ? styles.outgoing : styles.incoming]}>
        {!outgoing ? <Text style={styles.messageAuthor}>{message.sender_name}</Text> : null}<Text style={[styles.messageBody, outgoing && styles.outgoingBody]}>{message.body}</Text><Text style={[styles.messageTime, outgoing && styles.outgoingTime]}>{formatLocaleTime(message.created_at, locale)}</Text>
      </View>; })}
    </ScrollView>}
    {sendError ? <Text style={styles.sendError}>{sendError}</Text> : null}
    {quickReplyData?.replies.length ? <ScrollView horizontal keyboardShouldPersistTaps="always" contentContainerStyle={styles.quickReplies}>{quickReplyData.replies.map((reply) => <Pressable key={reply.id} onPress={() => setBody(reply.body)} style={styles.quickReply}><Text style={styles.quickReplyText}>{reply.title}</Text></Pressable>)}</ScrollView> : null}
    <View style={styles.composer}><TextInput value={body} onChangeText={setBody} multiline maxLength={4000} placeholder="Write a message..." placeholderTextColor={colors.muted} style={styles.input} /><Pressable onPress={() => void send()} disabled={sending || !body.trim()} style={[styles.send, (!body.trim() || sending) && styles.sendDisabled]}>{sending ? <ActivityIndicator color={colors.white} size="small" /> : <Text style={styles.sendText}>Send</Text>}</Pressable></View>
  </KeyboardAvoidingView></SafeAreaView>;
}

const styles = StyleSheet.create({
  safe: { flex: 1, backgroundColor: '#f5f8fd' }, fill: { flex: 1, width: '100%', maxWidth: 680, alignSelf: 'center' }, header: { minHeight: 68, paddingHorizontal: 14, flexDirection: 'row', alignItems: 'center', gap: 10, borderBottomWidth: 1, borderBottomColor: colors.line, backgroundColor: colors.white }, back: { width: 34, height: 34, borderRadius: 12, backgroundColor: '#edf3ff', alignItems: 'center', justifyContent: 'center' }, backText: { color: colors.blue, fontSize: 25, lineHeight: 28 }, avatar: { width: 39, height: 39, borderRadius: 14, backgroundColor: '#e6efff', alignItems: 'center', justifyContent: 'center' }, initial: { color: colors.blue, fontSize: 15, fontWeight: '900' }, headerCopy: { flex: 1 }, name: { color: colors.ink, fontSize: 12, fontWeight: '900' }, service: { color: colors.muted, fontSize: 9, marginTop: 3 }, secure: { width: 27, height: 27, borderRadius: 14, alignItems: 'center', justifyContent: 'center', backgroundColor: '#e5f7ed' }, secureGlyph: { color: colors.green, fontSize: 12, fontWeight: '900' }, requestLabel: { flexDirection: 'row', justifyContent: 'space-between', paddingHorizontal: 16, paddingVertical: 10, backgroundColor: '#eef4ff' }, requestLabelText: { color: colors.blueDark, fontSize: 8, fontWeight: '900', letterSpacing: .8 }, secureCaption: { color: colors.muted, fontSize: 8 }, thread: { flex: 1 }, threadContent: { gap: 10, padding: 14, flexGrow: 1, justifyContent: 'flex-end' }, center: { flex: 1, justifyContent: 'center', alignItems: 'center', padding: 20 }, message: { maxWidth: '84%', alignSelf: 'flex-start', paddingHorizontal: 12, paddingVertical: 10, borderRadius: 16 }, incoming: { backgroundColor: colors.white, borderBottomLeftRadius: 4, borderWidth: 1, borderColor: colors.line }, outgoing: { alignSelf: 'flex-end', backgroundColor: colors.blue, borderBottomRightRadius: 4 }, messageAuthor: { color: colors.blue, fontSize: 8, fontWeight: '900', marginBottom: 4 }, messageBody: { color: colors.ink, fontSize: 12, lineHeight: 18 }, outgoingBody: { color: colors.white }, messageTime: { color: colors.muted, fontSize: 8, marginTop: 5, textAlign: 'right' }, outgoingTime: { color: '#ccdcff' }, quickReplies: { gap: 7, paddingHorizontal: 10, paddingVertical: 7, backgroundColor: colors.white }, quickReply: { paddingHorizontal: 10, paddingVertical: 7, borderRadius: 14, backgroundColor: '#eaf1ff' }, quickReplyText: { color: colors.blue, fontSize: 9, fontWeight: '800' }, composer: { flexDirection: 'row', alignItems: 'flex-end', gap: 8, padding: 11, borderTopWidth: 1, borderTopColor: colors.line, backgroundColor: colors.white }, input: { flex: 1, maxHeight: 100, minHeight: 43, paddingHorizontal: 12, paddingVertical: 11, borderRadius: 14, backgroundColor: '#f3f6fb', color: colors.ink, fontSize: 12 }, send: { minWidth: 59, height: 42, alignItems: 'center', justifyContent: 'center', borderRadius: 13, backgroundColor: colors.blue }, sendDisabled: { opacity: .5 }, sendText: { color: colors.white, fontSize: 10, fontWeight: '900' }, error: { color: '#a12b20', fontSize: 11, textAlign: 'center' }, sendError: { color: '#a12b20', fontSize: 10, paddingHorizontal: 13 }, retry: { color: colors.blue, marginTop: 8, fontWeight: '800' },
});
