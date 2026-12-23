import { Pressable, StyleSheet, View } from 'react-native';
import { LocalizedText as Text } from '@/localized-text';
import { useRouter } from 'expo-router';

import { AuthButton, AuthPage } from '@/features/auth/components/auth-ui';
import { useAuth } from '@/features/auth/auth-context';
import { colors } from '@/theme/tokens';

export default function AccountScreen() {
  const router = useRouter();
  const { user, signOut } = useAuth();

  return (
    <AuthPage title="Your account" subtitle="Manage your LocalPro sign-in.">
      {user ? <View style={styles.profile}>
        <Text style={styles.name}>{user.name}</Text>
        <Text style={styles.detail}>{user.email}</Text>
        <Text style={styles.badge}>{user.role === 'provider' ? `Service provider · ${user.profession ?? 'Profile pending'}` : user.role === 'admin' ? 'Administrator' : 'Customer'}</Text>
        {!!user.city && <Text style={styles.detail}>{user.city}, Volta Region</Text>}
        <AuthButton label="Log out" busy={false} onPress={async () => { await signOut(); router.replace('/'); }} />
      </View> : <View style={styles.profile}>
        <Text style={styles.detail}>You are not signed in.</Text>
        <AuthButton label="Sign in" busy={false} onPress={() => router.replace('/login')} />
        <Pressable onPress={() => router.push('/register')}><Text style={styles.link}>Create an account</Text></Pressable>
      </View>}
    </AuthPage>
  );
}

const styles = StyleSheet.create({
  profile: { marginTop: 7 },
  name: { color: colors.ink, fontSize: 20, fontWeight: '900' },
  detail: { marginTop: 6, color: colors.muted, fontSize: 13 },
  badge: { alignSelf: 'flex-start', marginTop: 13, overflow: 'hidden', paddingHorizontal: 10, paddingVertical: 7, borderRadius: 18, backgroundColor: '#eaf2ff', color: colors.blueDark, fontSize: 11, fontWeight: '800' },
  link: { color: colors.blue, textAlign: 'center', fontWeight: '800', padding: 13 },
});
