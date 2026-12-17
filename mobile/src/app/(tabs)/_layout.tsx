import AppTabs from '@/components/app-tabs';
import { useRouter } from 'expo-router';
import { useAuth } from '@/features/auth/auth-context';
import { useEffect } from 'react';

export default function TabLayout() {
  const { user, loading } = useAuth();
  const router = useRouter();
  useEffect(() => {
    if (loading) return;
    if (!user) router.replace('/login');
    else if (user.role === 'admin') router.replace('/account');
  }, [loading, router, user]);
  if (loading || !user || user.role === 'admin') return null;
  return <AppTabs />;
}
