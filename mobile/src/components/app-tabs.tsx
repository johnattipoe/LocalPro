import { NativeTabs } from 'expo-router/native-tabs';
import { useAuth } from '@/features/auth/auth-context';

export default function AppTabs() {
  const { user } = useAuth();
  return user?.role === 'provider' ? <ProviderTabs /> : <CustomerTabs />;
}

function CustomerTabs() {
  return (
    <NativeTabs backgroundColor="#ffffff" indicatorColor="#eaf1ff" labelStyle={{ selected: { color: '#0755d9' } }} iconColor={{ default: '#687895', selected: '#0755d9' }}>
      <NativeTabs.Trigger name="home"><NativeTabs.Trigger.Label>Home</NativeTabs.Trigger.Label><NativeTabs.Trigger.Icon sf="house.fill" md="home" /></NativeTabs.Trigger>
      <NativeTabs.Trigger name="services"><NativeTabs.Trigger.Label>Services</NativeTabs.Trigger.Label><NativeTabs.Trigger.Icon sf="magnifyingglass" md="search" /></NativeTabs.Trigger>
      <NativeTabs.Trigger name="requests"><NativeTabs.Trigger.Label>Requests</NativeTabs.Trigger.Label><NativeTabs.Trigger.Icon sf="doc.text" md="assignment" /></NativeTabs.Trigger>
      <NativeTabs.Trigger name="bookings"><NativeTabs.Trigger.Label>Bookings</NativeTabs.Trigger.Label><NativeTabs.Trigger.Icon sf="calendar" md="calendar_month" /></NativeTabs.Trigger>
      <NativeTabs.Trigger name="more"><NativeTabs.Trigger.Label>More</NativeTabs.Trigger.Label><NativeTabs.Trigger.Icon sf="ellipsis" md="more_horiz" /></NativeTabs.Trigger>
    </NativeTabs>
  );
}

function ProviderTabs() {
  return (
    <NativeTabs backgroundColor="#ffffff" indicatorColor="#eaf1ff" labelStyle={{ selected: { color: '#0755d9' } }} iconColor={{ default: '#687895', selected: '#0755d9' }}>
      <NativeTabs.Trigger name="provider"><NativeTabs.Trigger.Label>Home</NativeTabs.Trigger.Label><NativeTabs.Trigger.Icon sf="house.fill" md="home" /></NativeTabs.Trigger>
      <NativeTabs.Trigger name="requests"><NativeTabs.Trigger.Label>Requests</NativeTabs.Trigger.Label><NativeTabs.Trigger.Icon sf="doc.text" md="assignment" /></NativeTabs.Trigger>
      <NativeTabs.Trigger name="provider-services"><NativeTabs.Trigger.Label>Services</NativeTabs.Trigger.Label><NativeTabs.Trigger.Icon sf="wrench.and.screwdriver.fill" md="handyman" /></NativeTabs.Trigger>
      <NativeTabs.Trigger name="earnings"><NativeTabs.Trigger.Label>Earnings</NativeTabs.Trigger.Label><NativeTabs.Trigger.Icon sf="creditcard.fill" md="account_balance_wallet" /></NativeTabs.Trigger>
      <NativeTabs.Trigger name="more"><NativeTabs.Trigger.Label>More</NativeTabs.Trigger.Label><NativeTabs.Trigger.Icon sf="ellipsis" md="more_horiz" /></NativeTabs.Trigger>
    </NativeTabs>
  );
}
