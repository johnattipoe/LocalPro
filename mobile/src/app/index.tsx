import { useEffect } from 'react';
import { ActivityIndicator, StyleSheet, View } from 'react-native';
import { useRouter } from 'expo-router';

import { useAuth } from '@/features/auth/auth-context';
import { colors } from '@/theme/tokens';

export default function StartScreen() {
  const router = useRouter();
  const { user, loading } = useAuth();

  useEffect(() => {
    if (loading) return;
    if (!user) router.replace('/login');
    else if (user.role === 'provider') router.replace('/(tabs)/provider');
    else if (user.role === 'admin') router.replace('/admin' as never);
    else router.replace('/(tabs)/home');
  }, [loading, router, user]);

  return <View style={styles.screen}><ActivityIndicator color={colors.blue} size="large" /></View>;
}

const styles = StyleSheet.create({ screen: { flex: 1, justifyContent: 'center', backgroundColor: colors.canvas } });
