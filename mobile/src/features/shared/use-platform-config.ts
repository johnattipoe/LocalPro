import { useCallback, useEffect, useState } from 'react';

import { apiRequest } from '@/services/api/client';

export type MobilePlatformConfig = {
  app_name: string;
  cities: string[];
  registration_open: boolean;
  currency: string;
};

export function usePlatformConfig() {
  const [config, setConfig] = useState<MobilePlatformConfig | null>(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');

  const reload = useCallback(async () => {
    setLoading(true);
    setError('');
    try {
      const result = await apiRequest<MobilePlatformConfig>('/api/mobile/auth/config');
      const cities = Array.isArray(result.cities) ? result.cities.filter((city) => typeof city === 'string' && city.trim() !== '') : [];
      if (!cities.length || typeof result.registration_open !== 'boolean') {
        throw new Error('The platform configuration response is incomplete.');
      }
      setConfig({ ...result, cities });
    } catch (cause) {
      setConfig(null);
      setError(cause instanceof Error ? cause.message : 'Could not load platform configuration.');
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    // eslint-disable-next-line react-hooks/set-state-in-effect -- Start the initial API-backed configuration load on mount.
    void reload();
  }, [reload]);

  return { config, loading, error, reload };
}
