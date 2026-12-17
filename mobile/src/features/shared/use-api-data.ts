import { useCallback, useRef, useState } from 'react';
import { useFocusEffect } from 'expo-router';

import { useAuth } from '@/features/auth/auth-context';
import { apiRequest } from '@/services/api/client';

export function useApiData<T>(path: string) {
  const { token } = useAuth();
  const [data, setData] = useState<T | null>(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const requestSequence = useRef(0);

  const reload = useCallback(async () => {
    const sequence = ++requestSequence.current;
    if (!token) {
      setLoading(false);
      setData(null);
      return;
    }
    setLoading(true);
    setError('');
    try {
      const result = await apiRequest<T>(path, {}, token);
      if (sequence === requestSequence.current) setData(result);
    } catch (cause) {
      if (sequence === requestSequence.current) setError(cause instanceof Error ? cause.message : 'Could not load LocalPro data.');
    } finally {
      if (sequence === requestSequence.current) setLoading(false);
    }
  }, [path, token]);

  useFocusEffect(useCallback(() => {
    void reload();
    return () => { requestSequence.current += 1; };
  }, [reload]));
  return { data, loading, error, reload };
}
