import { PropsWithChildren, useCallback, useState } from 'react';
import { ActivityIndicator, Pressable, RefreshControl, ScrollView, StyleSheet, View } from 'react-native';
import { LocalizedText as Text } from '@/localized-text';
import { useLanguage } from '@/language-context';
import { SafeAreaView } from 'react-native-safe-area-context';
import { useFocusEffect, useRouter } from 'expo-router';

import { useAuth } from '@/features/auth/auth-context';
import { apiRequest } from '@/services/api/client';
import { colors, radius, spacing } from '@/theme/tokens';

export function AppPage({ title, subtitle, loading, error, onRefresh, children }: PropsWithChildren<{
  title: string; subtitle?: string; loading?: boolean; error?: string; onRefresh?: () => void;
}>) {
  const { t } = useLanguage();
  const router = useRouter();
  const { user, token, signOut } = useAuth();
  const [profileMenuOpen, setProfileMenuOpen] = useState(false);
  const [unreadNotifications, setUnreadNotifications] = useState(0);
  const refreshNotifications = useCallback(async () => {
    if (!token) { setUnreadNotifications(0); return; }
    try {
      const data = await apiRequest<{ unread_count: number }>('/api/mobile/notifications', {}, token);
      setUnreadNotifications(data.unread_count ?? 0);
    } catch { setUnreadNotifications(0); }
  }, [token]);
  useFocusEffect(useCallback(() => { void refreshNotifications(); }, [refreshNotifications]));
  const initials = (user?.name ?? 'LocalPro').trim().split(/\s+/).slice(0, 2).map((part) => part[0]).join('').toUpperCase();
  const profilePath = user?.role === 'admin' ? '/account' : '/profile';
  const dashboardPath = user?.role === 'provider' ? '/provider' : user?.role === 'admin' ? '/account' : '/home';
  const settingsPath = user?.role === 'provider' ? '/profile?section=availability' : profilePath;
  const openPath = (path: string) => {
    setProfileMenuOpen(false);
    router.push(path as never);
  };
  const logout = async () => {
    setProfileMenuOpen(false);
    await signOut();
    router.replace('/login');
  };
  return (
    <SafeAreaView style={styles.safe} edges={['top']}>
      <View style={styles.stickyHeader}>
        <View style={styles.headerMain}>
          <View style={styles.brandRow}><View style={styles.mark}><Text style={styles.markText}>⌂</Text></View><View><Text style={styles.brand}>Local<Text style={styles.pro}>Pro</Text></Text><Text style={styles.tag}>GOOD PEOPLE · GOOD WORK</Text></View></View>
          <View style={styles.headerActions}>
            {onRefresh ? <Pressable onPress={onRefresh} style={styles.headerAction} accessibilityRole="button" accessibilityLabel={t('Refresh this page')}>{loading ? <ActivityIndicator size="small" color={colors.blue} /> : <Text style={styles.refreshText}>↻</Text>}</Pressable> : null}
            <Pressable onPress={() => router.push('/messages')} style={styles.headerAction} accessibilityRole="button" accessibilityLabel={t('Open messages')}><Text style={styles.actionGlyph}>✉</Text></Pressable>
            <Pressable onPress={() => router.push('/notifications')} style={styles.headerAction} accessibilityRole="button" accessibilityLabel={t('Open notifications') + (unreadNotifications ? `, ${unreadNotifications} ${t('unread')}` : '')}><Text style={styles.notificationGlyph}>!</Text>{unreadNotifications > 0 ? <View style={styles.notificationBadge}><Text style={styles.notificationBadgeText}>{unreadNotifications > 9 ? '9+' : unreadNotifications}</Text></View> : null}</Pressable>
            <Pressable onPress={() => setProfileMenuOpen((open) => !open)} style={[styles.profileAction, profileMenuOpen && styles.profileActionOpen]} accessibilityRole="button" accessibilityLabel={t('Open account menu')} accessibilityState={{ expanded: profileMenuOpen }}><Text style={styles.profileInitial}>{initials || 'U'}</Text><Text style={styles.profileChevron}>{profileMenuOpen ? '⌃' : '⌄'}</Text></Pressable>
          </View>
        </View>
        <View style={styles.headerLocation}><Text style={styles.locationPin}>⌖</Text><Text style={styles.locationText}>{user?.city ?? 'Ho'}, Volta Region</Text><View style={styles.onlineMark} /><Text style={styles.onlineText}>LOCALPRO</Text></View>
      </View>
      {profileMenuOpen ? <View style={styles.menuLayer}>
        <Pressable style={styles.menuBackdrop} onPress={() => setProfileMenuOpen(false)} accessibilityRole="button" accessibilityLabel={t('Close account menu')} />
        <View style={styles.profileMenu}>
          <View style={styles.menuIdentity}>
            <View style={styles.menuAvatar}><Text style={styles.menuInitial}>{initials || 'U'}</Text><View style={styles.avatarOnline} /></View>
            <View style={styles.menuIdentityText}>
              <Text style={styles.menuName} numberOfLines={1}>{user?.name ?? 'LocalPro member'}</Text>
              <Text style={styles.menuEmail} numberOfLines={1}>{user?.email ?? 'Signed in account'}</Text>
              <View style={styles.rolePill}><Text style={styles.menuRole}>{user?.role === 'provider' ? 'SERVICE PROVIDER' : user?.role === 'admin' ? 'ADMINISTRATOR' : 'CUSTOMER'}</Text></View>
            </View>
          </View>
          <Text style={styles.menuSectionLabel}>YOUR ACCOUNT</Text>
          <MenuAction icon="HOME" label="Dashboard" onPress={() => openPath(dashboardPath)} />
          {user?.role !== 'admin' ? <MenuAction icon="ME" label="My profile" onPress={() => openPath(profilePath)} /> : null}
          <MenuAction icon="SET" label={user?.role === 'provider' ? 'Availability' : 'Account settings'} onPress={() => openPath(settingsPath)} />
          <Text style={styles.menuSectionLabel}>STAY CONNECTED</Text>
          <MenuAction icon="ALERT" label="Notifications" onPress={() => openPath('/notifications')} />
          {user?.role === 'customer' ? <MenuAction icon="PAY" label="Payments" onPress={() => openPath('/payments')} /> : null}
          {user?.role !== 'admin' ? <><MenuAction icon="CHAT" label="Messages" onPress={() => openPath('/messages')} /><MenuAction icon="MORE" label="More options" onPress={() => openPath('/more')} /></> : null}
          <View style={styles.menuDivider} />
          <MenuAction icon="OUT" label="Log out" danger onPress={() => void logout()} />
        </View>
      </View> : null}
      <ScrollView contentContainerStyle={styles.content} keyboardShouldPersistTaps="handled" refreshControl={onRefresh ? <RefreshControl refreshing={!!loading} onRefresh={onRefresh} tintColor={colors.blue} colors={[colors.blue]} /> : undefined}>
        <View style={styles.heading}><View style={styles.headingAccent} /><View style={styles.headingCopy}><Text style={styles.title}>{title}</Text>{subtitle ? <Text style={styles.subtitle}>{subtitle}</Text> : null}</View></View>
        {loading ? <View style={styles.loading}><ActivityIndicator size="large" color={colors.blue} /></View> : null}
        {error ? <View style={styles.error}><Text style={styles.errorText}>{error}</Text>{onRefresh ? <Pressable onPress={onRefresh}><Text style={styles.retry}>Try again</Text></Pressable> : null}</View> : null}
        {children}
      </ScrollView>
    </SafeAreaView>
  );
}

function MenuAction({ icon, label, onPress, danger = false }: { icon: string; label: string; onPress: () => void; danger?: boolean }) {
  return <Pressable onPress={onPress} style={({ pressed }) => [styles.menuAction, danger && styles.menuLogout, pressed && styles.menuActionPressed]} accessibilityRole="button"><View style={[styles.menuActionIconWrap, danger && styles.menuActionIconDanger]}><Text style={[styles.menuActionIcon, danger && styles.menuDanger]}>{icon}</Text></View><Text style={[styles.menuActionLabel, danger && styles.menuDanger]}>{label}</Text><Text style={[styles.menuActionArrow, danger && styles.menuDanger]}>›</Text></Pressable>;
}

export function DataCard({ title, subtitle, trailing, onPress }: { title: string; subtitle?: string; trailing?: string; onPress?: () => void }) {
  const content = <><View style={styles.cardCopy}><Text style={styles.cardTitle}>{title}</Text>{subtitle ? <Text style={styles.cardSubtitle}>{subtitle}</Text> : null}</View>{trailing ? <Text style={styles.trailing}>{trailing}</Text> : null}</>;
  return onPress ? <Pressable onPress={onPress} style={styles.card}>{content}</Pressable> : <View style={styles.card}>{content}</View>;
}

export function EmptyState({ children }: PropsWithChildren) {
  return <View style={styles.empty}><Text style={styles.emptyText}>{children}</Text></View>;
}

const styles = StyleSheet.create({
  safe: { flex: 1, backgroundColor: '#f5f8fd' },
  stickyHeader: { width: '100%', alignSelf: 'center', paddingHorizontal: spacing.md, paddingTop: 5, paddingBottom: 9, backgroundColor: colors.white, borderBottomWidth: 1, borderBottomColor: '#e8edf5', zIndex: 10, elevation: 3 },
  headerMain: { width: '100%', maxWidth: 648, minHeight: 49, alignSelf: 'center', flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between' },
  headerActions: { flexDirection: 'row', alignItems: 'center', gap: 7 },
  headerAction: { width: 34, height: 34, alignItems: 'center', justifyContent: 'center', borderRadius: 12, borderWidth: 1, borderColor: colors.line, backgroundColor: '#fbfcff' },
  actionGlyph: { color: colors.blue, fontSize: 16, fontWeight: '800' },
  notificationGlyph: { color: colors.blue, fontSize: 15, fontWeight: '900' },
  notificationBadge: { position: 'absolute', top: -4, right: -4, minWidth: 14, height: 14, paddingHorizontal: 3, alignItems: 'center', justifyContent: 'center', borderRadius: 8, backgroundColor: '#ed4e58', borderWidth: 1, borderColor: colors.white },
  notificationBadgeText: { color: colors.white, fontSize: 7, lineHeight: 10, fontWeight: '900' },
  profileAction: { width: 35, height: 35, alignItems: 'center', justifyContent: 'center', borderRadius: 13, backgroundColor: '#e7f0ff', borderWidth: 1, borderColor: '#d4e2fa' },
  profileActionOpen: { backgroundColor: '#dce9ff', borderColor: '#b8d0fa' },
  profileInitial: { color: colors.blueDark, fontSize: 11, fontWeight: '900' },
  profileChevron: { position: 'absolute', right: -5, bottom: -5, width: 13, height: 13, borderRadius: 7, textAlign: 'center', textAlignVertical: 'center', overflow: 'hidden', color: colors.blueDark, backgroundColor: colors.white, fontSize: 8, fontWeight: '900' },
  headerLocation: { width: '100%', maxWidth: 648, alignSelf: 'center', flexDirection: 'row', alignItems: 'center', gap: 5, paddingLeft: 2, paddingTop: 1 },
  locationPin: { color: '#087b67', fontSize: 11, fontWeight: '900' },
  locationText: { color: colors.muted, fontSize: 8, fontWeight: '700' },
  onlineMark: { width: 5, height: 5, marginLeft: 2, borderRadius: 3, backgroundColor: colors.green },
  onlineText: { color: '#087b67', fontSize: 7, letterSpacing: .8, fontWeight: '900' },
  menuLayer: { ...StyleSheet.absoluteFill, zIndex: 30, elevation: 16 },
  menuBackdrop: { ...StyleSheet.absoluteFill, backgroundColor: 'rgba(13,28,53,.10)' },
  profileMenu: { position: 'absolute', top: 54, right: spacing.md, width: 286, maxWidth: '92%', padding: 10, borderRadius: 20, borderWidth: 1, borderColor: '#e2eaf5', backgroundColor: colors.white, shadowColor: '#12203d', shadowOpacity: .2, shadowRadius: 24, shadowOffset: { width: 0, height: 11 }, elevation: 18 },
  menuIdentity: { flexDirection: 'row', alignItems: 'center', gap: 11, padding: 12, marginBottom: 9, borderRadius: 15, backgroundColor: '#f1f6ff', borderWidth: 1, borderColor: '#e5edfb' },
  menuAvatar: { position: 'relative', width: 48, height: 48, borderRadius: 17, alignItems: 'center', justifyContent: 'center', backgroundColor: '#dce9ff', borderWidth: 1, borderColor: '#c8dbff' },
  avatarOnline: { position: 'absolute', right: -2, bottom: -2, width: 12, height: 12, borderRadius: 6, backgroundColor: '#17ae78', borderWidth: 2, borderColor: colors.white },
  menuInitial: { color: colors.blueDark, fontSize: 15, fontWeight: '900' },
  menuIdentityText: { flex: 1, minWidth: 0 },
  menuName: { color: colors.ink, fontSize: 13, fontWeight: '900' },
  menuEmail: { color: colors.muted, fontSize: 9, marginTop: 3 },
  rolePill: { alignSelf: 'flex-start', marginTop: 6, paddingHorizontal: 7, paddingVertical: 3, borderRadius: 20, backgroundColor: '#e1f5ee' },
  menuRole: { color: '#087b67', fontSize: 7, letterSpacing: .8, fontWeight: '900' },
  menuSectionLabel: { marginTop: 7, marginBottom: 4, paddingHorizontal: 8, color: '#8a98ad', fontSize: 8, letterSpacing: 1, fontWeight: '900' },
  menuDivider: { height: 1, marginVertical: 7, backgroundColor: '#edf0f5' },
  menuAction: { minHeight: 43, flexDirection: 'row', alignItems: 'center', gap: 10, paddingHorizontal: 8, borderRadius: 12 },
  menuActionPressed: { backgroundColor: '#f0f5fc' },
  menuActionIconWrap: { width: 29, height: 29, alignItems: 'center', justifyContent: 'center', borderRadius: 10, backgroundColor: '#edf3ff' },
  menuActionIconDanger: { backgroundColor: '#fff0ef' },
  menuActionIcon: { color: colors.blue, fontSize: 7, letterSpacing: -.3, fontWeight: '900', textAlign: 'center' },
  menuLogout: { backgroundColor: '#fff8f7' },
  menuActionLabel: { flex: 1, color: colors.ink, fontSize: 11, fontWeight: '800' },
  menuActionArrow: { color: '#9aa6b8', fontSize: 19 },
  menuDanger: { color: '#b74136' },
  content: { width: '100%', maxWidth: 680, alignSelf: 'center', paddingHorizontal: spacing.md, paddingBottom: 38, gap: 14 },
  brandRow: { flexDirection: 'row', alignItems: 'center', gap: 9 },
  mark: { width: 41, height: 41, alignItems: 'center', justifyContent: 'center', borderRadius: 14, backgroundColor: colors.blue, borderWidth: 3, borderColor: '#dbe8ff' },
  markText: { color: colors.white, fontSize: 24, fontWeight: '900', marginTop: -2 },
  brand: { color: colors.ink, fontSize: 20, fontWeight: '900', letterSpacing: -.7 },
  pro: { color: colors.orange },
  tag: { marginTop: 2, color: '#8896aa', fontSize: 8, letterSpacing: 1, fontWeight: '900' },
  refreshText: { color: colors.blue, fontSize: 21, fontWeight: '700', lineHeight: 24 },
  heading: { marginTop: 3, flexDirection: 'row', gap: 10, alignItems: 'stretch' },
  headingAccent: { width: 4, borderRadius: 4, backgroundColor: colors.orange },
  headingCopy: { flex: 1 },
  title: { color: colors.ink, fontSize: 25, lineHeight: 30, fontWeight: '900', letterSpacing: -.6 },
  subtitle: { color: colors.muted, fontSize: 12, lineHeight: 18, marginTop: 4 },
  loading: { minHeight: 150, justifyContent: 'center' },
  error: { padding: 13, borderRadius: radius.md, borderWidth: 1, borderColor: '#ffd8d4', backgroundColor: '#fff1ef' },
  errorText: { color: '#a12b20', fontSize: 12 },
  retry: { color: colors.blue, fontSize: 12, fontWeight: '800', marginTop: 8 },
  card: { minHeight: 69, flexDirection: 'row', alignItems: 'center', gap: 10, padding: 14, borderRadius: radius.md, borderWidth: 1, borderColor: colors.line, backgroundColor: colors.white },
  cardCopy: { flex: 1 },
  cardTitle: { color: colors.ink, fontSize: 13, fontWeight: '900' },
  cardSubtitle: { color: colors.muted, fontSize: 11, lineHeight: 16, marginTop: 4 },
  trailing: { color: colors.blue, fontSize: 11, fontWeight: '900' },
  empty: { padding: 20, borderRadius: radius.md, backgroundColor: colors.white, borderWidth: 1, borderColor: colors.line },
  emptyText: { color: colors.muted, fontSize: 12, lineHeight: 18, textAlign: 'center' },
});
