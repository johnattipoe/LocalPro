import { Platform } from 'react-native';
import Constants from 'expo-constants';
import * as Device from 'expo-device';

const metroHostUri = Constants.expoConfig?.hostUri;
const metroHost = metroHostUri ? new URL(`http://${metroHostUri}`).hostname : null;
const isPrivateIpv4 = (host: string | null): host is string => !!host &&
  (/^10\./.test(host) || /^192\.168\./.test(host) || /^172\.(1[6-9]|2\d|3[01])\./.test(host));

// Expo Go on a phone must use the computer's LAN address. Android emulators
// use their special host bridge, while iOS simulators can use localhost.
const physicalDeviceHost = isPrivateIpv4(metroHost) ? metroHost : null;
const fallbackApiUrl = Device.isDevice && physicalDeviceHost
  ? `http://${physicalDeviceHost}:8000`
  : Platform.OS === 'android'
    ? 'http://10.0.2.2:8000'
    : 'http://127.0.0.1:8000';
export const API_BASE_URL = (process.env.EXPO_PUBLIC_API_URL || fallbackApiUrl).replace(/\/$/, '');

type ApiErrorPayload = { message?: string; errors?: Record<string, string[]> } | null;

export class ApiError extends Error {
  constructor(message: string, public readonly status: number, public readonly errors: Record<string, string[]> = {}) {
    super(message);
    this.name = 'ApiError';
  }
}

export async function apiRequest<T>(path: string, options: RequestInit = {}, token?: string): Promise<T> {
  if (!API_BASE_URL) {
    throw new Error('Set EXPO_PUBLIC_API_URL in mobile/.env before making API requests.');
  }

  let response: Response;
  const isMultipart = typeof FormData !== 'undefined' && options.body instanceof FormData;
  const controller = new AbortController();
  const abortFromCaller = () => controller.abort();
  if (options.signal?.aborted) controller.abort();
  else options.signal?.addEventListener('abort', abortFromCaller, { once: true });
  const timeout = setTimeout(() => controller.abort(), 15000);
  try {
    response = await fetch(`${API_BASE_URL}${path.startsWith('/') ? path : `/${path}`}`, {
      ...options,
      signal: controller.signal,
      headers: {
        Accept: 'application/json',
        ...(options.body && !isMultipart ? { 'Content-Type': 'application/json' } : {}),
        ...(token ? { Authorization: `Bearer ${token}` } : {}),
        ...options.headers,
      },
    });
    let payload: ApiErrorPayload = null;
    try {
      payload = await response.json() as ApiErrorPayload;
    } catch (cause) {
      if (cause instanceof Error && cause.name === 'AbortError') throw cause;
    }
    if (!response.ok) {
      throw new ApiError(payload?.message ?? 'LocalPro could not complete that request.', response.status, payload?.errors ?? {});
    }
    return payload as T;
  } catch (cause) {
    if (cause instanceof ApiError) throw cause;
    if (cause instanceof Error && cause.name === 'AbortError') {
      throw new Error(`LocalPro did not respond within 15 seconds at ${API_BASE_URL}. Check the server and device network, then try again.`);
    }
    throw new Error(`Cannot connect to LocalPro at ${API_BASE_URL}. Start Laravel with "php artisan serve --host 0.0.0.0" and make sure this device can reach your computer on the same Wi-Fi. Set EXPO_PUBLIC_API_URL in mobile/.env if needed.`);
  } finally {
    clearTimeout(timeout);
    options.signal?.removeEventListener('abort', abortFromCaller);
  }
}
