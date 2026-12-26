import { Stack, useRouter } from 'expo-router';
import { useEffect } from 'react';
import { Platform } from 'react-native';
import Constants from 'expo-constants';
import * as Device from 'expo-device';
import * as Notifications from 'expo-notifications';
import { AndroidImportance } from 'expo-notifications';
import { AuthProvider, storePushToken, useAuth } from '@/features/auth/auth-context';
import { apiRequest } from '@/services/api/client';
import { LanguageProvider } from '@/language-context';

Notifications.setNotificationHandler({ handleNotification: async () => ({ shouldShowBanner: true, shouldShowList: true, shouldPlaySound: true, shouldSetBadge: true }) });

export default function RootLayout() {
  return (
    <LanguageProvider>
      <AuthProvider>
        <PushRegistration />
        <Stack screenOptions={{ headerShown: false, animation: 'slide_from_right' }}>
          <Stack.Screen name="index" />
          <Stack.Screen name="(tabs)" />
          <Stack.Screen name="login" />
          <Stack.Screen name="register" />
          <Stack.Screen name="verify-phone" />
          <Stack.Screen name="social-phone" />
          <Stack.Screen name="forgot-password" />
          <Stack.Screen name="reset-password" />
          <Stack.Screen name="account" />
          <Stack.Screen name="security" />
          <Stack.Screen name="notifications" />
          <Stack.Screen name="payments" />
          <Stack.Screen name="payment-result" />
          <Stack.Screen name="professional/[providerId]" />
        </Stack>
      </AuthProvider>
    </LanguageProvider>
  );
}

function PushRegistration() {
  const router = useRouter();
  const { token, user } = useAuth();
  useEffect(() => {
    if (!token || !user || Platform.OS === 'web' || !Device.isDevice) return;
    let active = true;
    const register = async () => {
      try {
        if (Platform.OS === 'android') {
          await Notifications.setNotificationChannelAsync('localpro-updates', { name: 'LocalPro updates', importance: AndroidImportance.DEFAULT, vibrationPattern: [0, 250, 250, 250], lightColor: '#0755D9' });
        }
        let permission = await Notifications.getPermissionsAsync();
        if (!permission.granted) permission = await Notifications.requestPermissionsAsync();
        if (!permission.granted || !active) return;
        const projectId = Constants.easConfig?.projectId ?? Constants.expoConfig?.extra?.eas?.projectId ?? process.env.EXPO_PUBLIC_EAS_PROJECT_ID;
        if (!projectId) {
          console.warn('Set EXPO_PUBLIC_EAS_PROJECT_ID to enable mobile push notifications.');
          return;
        }
        const expoToken = (await Notifications.getExpoPushTokenAsync({ projectId })).data;
        if (!active) return;
        await apiRequest('/api/mobile/notifications/push-token', { method: 'POST', body: JSON.stringify({ token: expoToken, platform: Platform.OS }) }, token);
        await storePushToken(expoToken);
      } catch (error) {
        console.warn('LocalPro could not register push notifications.', error);
      }
    };
    void register();
    const responseListener = Notifications.addNotificationResponseReceivedListener((response) => {
      const destination = response.notification.request.content.data?.path;
      if (destination === '/requests' || destination === '/notifications'
        || (typeof destination === 'string' && /^\/messages\/\d+$/.test(destination))) {
        router.push(destination as never);
      } else {
        router.push('/notifications');
      }
    });
    return () => { active = false; responseListener.remove(); };
  }, [router, token, user]);
  return null;
}
