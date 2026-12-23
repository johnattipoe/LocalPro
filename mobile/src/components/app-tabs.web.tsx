import { Tabs, TabList, TabSlot, TabTrigger } from 'expo-router/ui';
import type { Href } from 'expo-router';
import { StyleSheet, View } from 'react-native';
import { LocalizedText as Text } from '@/localized-text';

import { useAuth } from '@/features/auth/auth-context';
import { colors } from '@/theme/tokens';

type TabDefinition = { name: string; href: Href; label: string };
const customerTabs: TabDefinition[] = [
  { name: 'home', href: '/home', label: 'Home' }, { name: 'services', href: '/services', label: 'Services' }, { name: 'requests', href: '/requests', label: 'Requests' },
  { name: 'bookings', href: '/bookings', label: 'Bookings' }, { name: 'more', href: '/more', label: '••• More' },
];
const providerTabs: TabDefinition[] = [
  { name: 'provider', href: '/provider', label: 'Home' }, { name: 'requests', href: '/requests', label: 'Requests' }, { name: 'provider-services', href: '/provider-services', label: 'Services' },
  { name: 'earnings', href: '/earnings', label: 'Earnings' }, { name: 'more', href: '/more', label: '••• More' },
];

export default function AppTabs() {
  const { user } = useAuth();
  const tabs = user?.role === 'provider' ? providerTabs : customerTabs;
  return (
    <Tabs>
      <View style={styles.screen}>
        <TabSlot style={styles.slot} />
        <TabList style={styles.tabList}>
          {tabs.map(({ name, href, label }) => <TabTrigger key={name} name={name} href={href} style={styles.tab}><Text style={styles.tabText}>{label}</Text></TabTrigger>)}
        </TabList>
      </View>
    </Tabs>
  );
}

const styles = StyleSheet.create({
  screen: { flex: 1 },
  slot: { flex: 1 },
  tabList: { minHeight: 58, flexDirection: 'row', justifyContent: 'space-around', alignItems: 'center', borderTopColor: '#e3eaf4', borderTopWidth: 1, backgroundColor: colors.white },
  tab: { flex: 1, alignItems: 'center', justifyContent: 'center', paddingVertical: 14 },
  tabText: { color: colors.blue, fontSize: 11, fontWeight: '800' },
});
