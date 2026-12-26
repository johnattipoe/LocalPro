import { useState } from 'react';
import { ActivityIndicator, Linking, Pressable, StyleSheet, View } from 'react-native';
import { LocalizedText as Text } from '@/localized-text';
import { useRouter } from 'expo-router';

import { AppPage } from '@/components/app-page';
import { SectionHeading } from '@/components/customer-ui';
import { useAuth } from '@/features/auth/auth-context';
import { useApiData } from '@/features/shared/use-api-data';
import { apiRequest, API_BASE_URL } from '@/services/api/client';
import { colors } from '@/theme/tokens';

type Conversation = { unread: number };
type NotificationCount = { unread_count: number };
type MenuItem = { icon: string; title: string; detail: string; path: string; tone: string };

export default function MoreScreen() {
  const router = useRouter();
  const { user, token, signOut } = useAuth();
  const [connectionState, setConnectionState] = useState<'idle' | 'checking' | 'connected' | 'failed'>('idle');
  const [connectionMessage, setConnectionMessage] = useState('Check that this app can reach your LocalPro account.');
  const provider = user?.role === 'provider';
  const { data, loading, error, reload } = useApiData<{ conversations: Conversation[] }>('/api/mobile/messages');
  const { data: notificationData } = useApiData<NotificationCount>('/api/mobile/notifications');
  const unread = data?.conversations.reduce((total, conversation) => total + conversation.unread, 0) ?? 0;
  const personalItems: MenuItem[] = provider ? [
    { icon: '!', title: 'Notifications', detail: `${notificationData?.unread_count ?? 0} unread updates`, path: '/notifications', tone: '#fff1dc' },
    { icon: '☷', title: 'Notification preferences', detail: 'Choose SMS update preferences', path: '/settings', tone: '#edf4ff' },
    { icon: '✎', title: 'Quick replies', detail: 'Reusable messages for conversations', path: '/quick-replies', tone: '#eaf1ff' },
    { icon: '◈', title: 'LocalPro Help', detail: 'Ask about using the app', path: '/assistant', tone: '#e6f7ef' },
    { icon: '⌖', title: 'Map directory', detail: 'Open public provider pins in maps', path: '/map', tone: '#e6f7ef' },
    { icon: '?', title: 'Password & security', detail: 'Update your password and protect your account', path: '/security', tone: '#edf4ff' },
    { icon: '✉', title: 'Messages', detail: unread ? `${unread} new message${unread === 1 ? '' : 's'}` : 'Talk with your customers', path: '/messages', tone: '#eaf1ff' },
    { icon: '♙', title: 'Provider profile', detail: 'Edit your public business details', path: '/profile', tone: '#e6f7ef' },
    { icon: '◷', title: 'Availability', detail: 'Set working days and request status', path: '/profile?section=availability', tone: '#fff1dc' },
    { icon: '★', title: 'Customer reviews', detail: 'See feedback on your work', path: '/profile?section=reviews', tone: '#fff5e8' },
  ] : [
    { icon: '!', title: 'Notifications', detail: `${notificationData?.unread_count ?? 0} unread updates`, path: '/notifications', tone: '#fff1dc' },
    { icon: '☷', title: 'Notification preferences', detail: 'Choose SMS update preferences', path: '/settings', tone: '#edf4ff' },
    { icon: '✎', title: 'Quick replies', detail: 'Reusable messages for conversations', path: '/quick-replies', tone: '#eaf1ff' },
    { icon: '◈', title: 'LocalPro Help', detail: 'Ask about using the app', path: '/assistant', tone: '#e6f7ef' },
    { icon: '⌖', title: 'Map directory', detail: 'Open public provider pins in maps', path: '/map', tone: '#e6f7ef' },
    { icon: '?', title: 'Password & security', detail: 'Update your password and protect your account', path: '/security', tone: '#edf4ff' },
    { icon: '₵', title: 'Payments', detail: 'View completed and pending payments', path: '/payments', tone: '#e6f7ef' },
    { icon: '✉', title: 'Messages', detail: unread ? `${unread} new message${unread === 1 ? '' : 's'}` : 'Chat with your professional', path: '/messages', tone: '#eaf1ff' },
    { icon: '♙', title: 'My profile', detail: 'Edit your account and service area', path: '/profile', tone: '#e6f7ef' },
    { icon: '♥', title: 'Saved professionals', detail: 'Your favourite local experts', path: '/profile?section=favorites', tone: '#fff1ef' },
    { icon: '★', title: 'My reviews', detail: 'Feedback you have shared', path: '/profile?section=reviews', tone: '#fff5e8' },
  ];
  const workItems: MenuItem[] = provider ? [
    { icon: '▤', title: 'Service requests', detail: 'Respond to new job enquiries', path: '/requests', tone: '#fff1dc' },
    { icon: '⚒', title: 'My service listings', detail: 'Edit or pause services', path: '/provider-services', tone: '#e6f7ef' },
    { icon: 'GH₵', title: 'Earnings & payouts', detail: 'Payments and payout requests', path: '/earnings', tone: '#eaf1ff' },
  ] : [
    { icon: '▤', title: 'My requests', detail: 'Check the status of every job', path: '/requests', tone: '#fff1dc' },
    { icon: '▦', title: 'My bookings', detail: 'See your scheduled services', path: '/bookings', tone: '#e6f7ef' },
    { icon: '⌕', title: 'Find a professional', detail: 'Browse verified local services', path: '/services', tone: '#eaf1ff' },
  ];

  const navigate = (path: string) => router.push(path as never);
  const openWebsite = (path: string) => { void Linking.openURL(`${API_BASE_URL}${path}`); };
  const logout = async () => { await signOut(); router.replace('/login'); };
  const checkConnection = async () => {
    if (!token) return;
    setConnectionState('checking');
    setConnectionMessage('Checking the LocalPro server…');
    try {
      await apiRequest('/api/mobile/auth/user', {}, token);
      setConnectionState('connected');
      setConnectionMessage('Connected. Your account and mobile API are responding.');
    } catch (cause) {
      setConnectionState('failed');
      setConnectionMessage(cause instanceof Error ? cause.message : 'Could not reach LocalPro. Check the server and your network.');
    }
  };

  return <AppPage title="More from LocalPro" subtitle="Your account, useful shortcuts and information about the community." loading={loading && !data} error={error} onRefresh={reload}>
    <View style={[styles.profileCard, provider && styles.providerCard]}><View style={[styles.avatar, provider && styles.providerAvatar]}><Text style={[styles.initial, provider && styles.providerInitial]}>{user?.name.charAt(0).toUpperCase()}</Text></View><View style={styles.profileCopy}><Text style={styles.profileName}>{user?.name}</Text><Text style={styles.profileRole}>{provider ? `${user?.profession ?? 'Service provider'} · LocalPro Provider` : 'LocalPro Customer'}</Text></View><Pressable onPress={() => navigate('/profile')} style={styles.profileButton}><Text style={styles.profileButtonText}>Profile  ›</Text></Pressable></View>
    <SectionHeading title={provider ? 'Your account' : 'Your account'} />
    <View style={styles.grid}>{personalItems.map((item) => <MenuCard key={item.title} item={item} onPress={() => navigate(item.path)} />)}</View>
    <SectionHeading title={provider ? 'Business tools' : 'Your activity'} />
    <View style={styles.grid}>{workItems.map((item) => <MenuCard key={item.title} item={item} onPress={() => navigate(item.path)} />)}</View>
    <View style={styles.infoCard}><Text style={styles.infoEyebrow}>GOOD PEOPLE · GOOD WORK</Text><Text style={styles.infoTitle}>Local services, built around trust.</Text><Text style={styles.infoText}>LocalPro helps customers and independent professionals connect across Ho and the Volta Region.</Text><Pressable onPress={() => openWebsite('/about')} style={styles.aboutButton}><Text style={styles.aboutButtonText}>About LocalPro  ↗</Text></Pressable></View>
    <SectionHeading title="Help & information" />
    <View style={styles.linksCard}>
      <WebsiteLink icon="◎" title="How LocalPro works" detail="Learn how customers and professionals connect" onPress={() => openWebsite('/how-it-works')} />
      <WebsiteLink icon="?" title="Contact support" detail="Get help with an account, job or payment" onPress={() => openWebsite('/contact')} />
      <WebsiteLink icon="▤" title="Privacy policy" detail="How LocalPro handles account information" onPress={() => openWebsite('/privacy')} />
      <WebsiteLink icon="▤" title="Terms of service" detail="Read the rules for using LocalPro" onPress={() => openWebsite('/terms')} last />
    </View>
    <SectionHeading title="App connection" />
    <View style={styles.connectionCard}>
      <View style={styles.connectionTop}>
        <View style={[styles.connectionDot, connectionState === 'connected' && styles.connectionDotOnline, connectionState === 'failed' && styles.connectionDotFailed]} />
        <Text style={styles.connectionTitle}>{connectionState === 'checking' ? 'Checking connection' : connectionState === 'connected' ? 'Connected to LocalPro' : connectionState === 'failed' ? 'Connection problem' : 'Check your connection'}</Text>
      </View>
      <Text style={styles.connectionMessage}>{connectionMessage}</Text>
      <Pressable accessibilityRole="button" onPress={() => void checkConnection()} disabled={connectionState === 'checking'} style={({ pressed }) => [styles.connectionButton, pressed && styles.pressed, connectionState === 'checking' && styles.connectionButtonDisabled]}>
        {connectionState === 'checking' ? <ActivityIndicator color={colors.white} size="small" /> : <Text style={styles.connectionButtonText}>Test connection</Text>}
      </Pressable>
    </View>
    {error ? <Text style={styles.error}>{error}</Text> : null}
    <Pressable onPress={() => void logout()} style={styles.logout}><Text style={styles.logoutIcon}>↗</Text><Text style={styles.logoutText}>Log out</Text></Pressable>
    <Text style={styles.version}>LOCALPRO · HO, VOLTA REGION</Text>
  </AppPage>;
}

function MenuCard({ item, onPress }: { item: MenuItem; onPress: () => void }) {
  return <Pressable onPress={onPress} style={({ pressed }) => [styles.menuCard, pressed && styles.pressed]}><View style={[styles.menuIcon, { backgroundColor: item.tone }]}><Text style={styles.menuGlyph}>{item.icon}</Text></View><Text style={styles.menuTitle}>{item.title}</Text><Text style={styles.menuDetail}>{item.detail}</Text><Text style={styles.menuArrow}>Open  ›</Text></Pressable>;
}

function WebsiteLink({ icon, title, detail, onPress, last = false }: { icon: string; title: string; detail: string; onPress: () => void; last?: boolean }) {
  return <Pressable onPress={onPress} style={[styles.websiteLink, last && styles.lastLink]}><View style={styles.websiteIcon}><Text style={styles.websiteGlyph}>{icon}</Text></View><View style={styles.websiteCopy}><Text style={styles.websiteTitle}>{title}</Text><Text style={styles.websiteDetail}>{detail}</Text></View><Text style={styles.websiteArrow}>›</Text></Pressable>;
}

const styles = StyleSheet.create({
  profileCard: { flexDirection: 'row', alignItems: 'center', gap: 10, padding: 13, borderRadius: 18, backgroundColor: '#104cc0' }, providerCard: { backgroundColor: '#0e4438' }, avatar: { width: 45, height: 45, borderRadius: 16, alignItems: 'center', justifyContent: 'center', backgroundColor: '#ffffff' }, providerAvatar: { backgroundColor: '#d9f8ec' }, initial: { color: colors.blue, fontSize: 18, fontWeight: '900' }, providerInitial: { color: '#087b67' }, profileCopy: { flex: 1 }, profileName: { color: colors.white, fontSize: 12, fontWeight: '900' }, profileRole: { color: '#d6e4ff', fontSize: 8, marginTop: 4 }, profileButton: { paddingHorizontal: 9, paddingVertical: 8, borderRadius: 10, backgroundColor: 'rgba(255,255,255,.16)' }, profileButtonText: { color: colors.white, fontSize: 9, fontWeight: '900' },
  grid: { flexDirection: 'row', flexWrap: 'wrap', gap: 8 }, menuCard: { width: '48%', flexGrow: 1, minHeight: 126, padding: 11, borderRadius: 16, borderWidth: 1, borderColor: colors.line, backgroundColor: colors.white }, pressed: { opacity: .78, transform: [{ scale: .985 }] }, menuIcon: { width: 31, height: 31, borderRadius: 11, alignItems: 'center', justifyContent: 'center' }, menuGlyph: { color: colors.blue, fontSize: 15, fontWeight: '900' }, menuTitle: { color: colors.ink, fontSize: 10, fontWeight: '900', marginTop: 9 }, menuDetail: { color: colors.muted, fontSize: 8, lineHeight: 12, marginTop: 3 }, menuArrow: { color: colors.blue, fontSize: 8, fontWeight: '900', marginTop: 8 },
  infoCard: { padding: 16, borderRadius: 19, backgroundColor: '#102d65' }, infoEyebrow: { color: '#b9ceff', fontSize: 8, letterSpacing: 1.3, fontWeight: '900' }, infoTitle: { color: colors.white, fontSize: 17, lineHeight: 22, fontWeight: '900', marginTop: 7 }, infoText: { color: '#d3e0ff', fontSize: 9, lineHeight: 14, marginTop: 5 }, aboutButton: { alignSelf: 'flex-start', marginTop: 11, paddingVertical: 8, paddingHorizontal: 11, borderRadius: 10, backgroundColor: colors.white }, aboutButtonText: { color: colors.blueDark, fontSize: 9, fontWeight: '900' }, linksCard: { paddingHorizontal: 12, borderWidth: 1, borderColor: colors.line, borderRadius: 17, backgroundColor: colors.white }, websiteLink: { minHeight: 60, flexDirection: 'row', alignItems: 'center', gap: 9, borderBottomWidth: 1, borderBottomColor: '#edf0f5' }, lastLink: { borderBottomWidth: 0 }, websiteIcon: { width: 29, height: 29, alignItems: 'center', justifyContent: 'center', borderRadius: 10, backgroundColor: '#edf4ff' }, websiteGlyph: { color: colors.blue, fontSize: 13, fontWeight: '900' }, websiteCopy: { flex: 1 }, websiteTitle: { color: colors.ink, fontSize: 9, fontWeight: '900' }, websiteDetail: { color: colors.muted, fontSize: 8, marginTop: 3 }, websiteArrow: { color: colors.muted, fontSize: 19 }, error: { color: '#a12b20', fontSize: 9 }, logout: { minHeight: 43, flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 7, borderWidth: 1, borderColor: '#f1d5d1', borderRadius: 12, backgroundColor: '#fff8f7' }, logoutIcon: { color: '#a12b20', fontSize: 14 }, logoutText: { color: '#a12b20', fontSize: 10, fontWeight: '900' }, version: { color: colors.muted, fontSize: 7, letterSpacing: 1.1, textAlign: 'center', paddingBottom: 2 },
  connectionCard: { padding: 14, borderWidth: 1, borderColor: colors.line, borderRadius: 16, backgroundColor: colors.white }, connectionTop: { flexDirection: 'row', alignItems: 'center', gap: 8 }, connectionDot: { width: 9, height: 9, borderRadius: 5, backgroundColor: '#8793a4' }, connectionDotOnline: { backgroundColor: '#0b9d68' }, connectionDotFailed: { backgroundColor: '#d54b42' }, connectionTitle: { color: colors.ink, fontSize: 10, fontWeight: '900' }, connectionMessage: { color: colors.muted, fontSize: 9, lineHeight: 14, marginTop: 7 }, connectionButton: { minHeight: 36, marginTop: 10, alignItems: 'center', justifyContent: 'center', borderRadius: 10, backgroundColor: colors.blue }, connectionButtonDisabled: { opacity: 0.7 }, connectionButtonText: { color: colors.white, fontSize: 9, fontWeight: '900' },
});
