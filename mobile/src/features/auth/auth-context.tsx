import * as SecureStore from 'expo-secure-store';
import * as Linking from 'expo-linking';
import * as WebBrowser from 'expo-web-browser';
import { createContext, PropsWithChildren, useCallback, useContext, useEffect, useMemo, useState } from 'react';
import { Platform } from 'react-native';

import { ApiError, apiRequest, API_BASE_URL } from '@/services/api/client';

const TOKEN_KEY = 'localpro.mobile.token';
const USER_KEY = 'localpro.mobile.user';
const PUSH_TOKEN_KEY = 'localpro.mobile.push-token';

export type LocalProUser = {
  id: number;
  name: string;
  email: string;
  phone: string | null;
  role: 'customer' | 'provider' | 'admin';
  city: string | null;
  profession: string | null;
  verification_status: string | null;
};

type AuthResponse = { token: string; user: LocalProUser; message: string };
export type PhoneVerificationRequired = {
  verification_required: true;
  challenge_token: string | null;
  phone: string;
  message: string;
  sms_sent: boolean;
};
export type SocialPhoneRequired = { verification_required: true; needs_phone: true; social_token: string; challenge_token: null; phone: ''; message: string; sms_sent: false };
type PhoneChangeVerified = { message: string; user: LocalProUser };
type AuthResult = AuthResponse | PhoneVerificationRequired;
type AuthContextValue = {
  user: LocalProUser | null;
  token: string | null;
  loading: boolean;
  signIn: (email: string, password: string) => Promise<AuthResult>;
  signInWithSocial: (provider: 'google' | 'facebook', role?: 'customer' | 'provider') => Promise<AuthResult | SocialPhoneRequired>;
  connectGoogleCalendar: () => Promise<{ connected: boolean; message: string }>;
  disconnectGoogleCalendar: () => Promise<{ connected: boolean; message: string }>;
  signUp: (details: Record<string, string>) => Promise<AuthResult>;
  verifyPhone: (challengeToken: string, code: string) => Promise<AuthResponse | PhoneChangeVerified>;
  resendPhoneCode: (challengeToken: string) => Promise<{ message: string }>;
  changePendingPhone: (challengeToken: string, phone: string) => Promise<{ message: string; challenge_token: string; phone: string; sms_sent: boolean }>;
  signOut: () => Promise<void>;
  updateUser: (user: LocalProUser) => void;
};

const AuthContext = createContext<AuthContextValue | null>(null);

async function readToken() {
  if (Platform.OS === 'web') {
    return typeof localStorage === 'undefined' ? null : localStorage.getItem(TOKEN_KEY);
  }
  return SecureStore.getItemAsync(TOKEN_KEY);
}

async function storeToken(token: string | null) {
  if (Platform.OS === 'web') {
    if (typeof localStorage !== 'undefined') {
      if (token) localStorage.setItem(TOKEN_KEY, token);
      else localStorage.removeItem(TOKEN_KEY);
    }
    return;
  }
  if (token) await SecureStore.setItemAsync(TOKEN_KEY, token);
  else await SecureStore.deleteItemAsync(TOKEN_KEY);
}

async function readCachedUser(): Promise<LocalProUser | null> {
  try {
    const value = Platform.OS === 'web'
      ? (typeof localStorage === 'undefined' ? null : localStorage.getItem(USER_KEY))
      : await SecureStore.getItemAsync(USER_KEY);
    if (!value) return null;
    const user = JSON.parse(value) as LocalProUser;
    return typeof user.id === 'number' && typeof user.name === 'string' &&
      ['customer', 'provider', 'admin'].includes(user.role) ? user : null;
  } catch {
    return null;
  }
}

async function storeCachedUser(user: LocalProUser | null) {
  const value = user ? JSON.stringify(user) : null;
  if (Platform.OS === 'web') {
    if (typeof localStorage !== 'undefined') {
      if (value) localStorage.setItem(USER_KEY, value);
      else localStorage.removeItem(USER_KEY);
    }
    return;
  }
  if (value) await SecureStore.setItemAsync(USER_KEY, value);
  else await SecureStore.deleteItemAsync(USER_KEY);
}

export async function storePushToken(token: string | null) {
  if (Platform.OS === 'web') {
    if (typeof localStorage !== 'undefined') {
      if (token) localStorage.setItem(PUSH_TOKEN_KEY, token);
      else localStorage.removeItem(PUSH_TOKEN_KEY);
    }
    return;
  }
  if (token) await SecureStore.setItemAsync(PUSH_TOKEN_KEY, token);
  else await SecureStore.deleteItemAsync(PUSH_TOKEN_KEY);
}

async function readPushToken() {
  if (Platform.OS === 'web') return typeof localStorage === 'undefined' ? null : localStorage.getItem(PUSH_TOKEN_KEY);
  return SecureStore.getItemAsync(PUSH_TOKEN_KEY);
}

export function AuthProvider({ children }: PropsWithChildren) {
  const [user, setUser] = useState<LocalProUser | null>(null);
  const [token, setToken] = useState<string | null>(null);
  const [loading, setLoading] = useState(true);

  const saveSession = useCallback(async (response: AuthResponse) => {
    await Promise.all([storeToken(response.token), storeCachedUser(response.user)]);
    setToken(response.token);
    setUser(response.user);
    return response;
  }, []);

  useEffect(() => {
    let active = true;
    (async () => {
      try {
        const saved = await readToken();
        if (!saved) {
          await storeCachedUser(null);
          return;
        }
        const cachedUser = await readCachedUser();
        if (active && cachedUser) {
          setToken(saved);
          setUser(cachedUser);
          setLoading(false);
        }
        try {
          const response = await apiRequest<{ user: LocalProUser }>('/api/mobile/auth/user', {}, saved);
          if (active) {
            setToken(saved);
            setUser(response.user);
            await storeCachedUser(response.user);
          }
        } catch (cause) {
          if (cause instanceof ApiError && (cause.status === 401 || cause.status === 403)) {
            await Promise.all([storeToken(null), storeCachedUser(null)]);
            if (active) {
              setToken(null);
              setUser(null);
            }
          } else if (active && !cachedUser) {
            setToken(null);
            setUser(null);
          }
        }
      } finally {
        if (active) setLoading(false);
      }
    })();
    return () => { active = false; };
  }, []);

  const signIn = useCallback(async (email: string, password: string) => {
    const response = await apiRequest<AuthResponse | PhoneVerificationRequired>('/api/mobile/auth/login', {
      method: 'POST', body: JSON.stringify({ email, password }),
    });
    return 'verification_required' in response ? response : saveSession(response);
  }, [saveSession]);

  const signInWithSocial = useCallback(async (provider: 'google' | 'facebook', role: 'customer' | 'provider' = 'customer') => {
    const redirectUri = Linking.createURL('oauth');
    const authUrl = `${API_BASE_URL}/auth/${provider}/redirect?mobile=1&role=${role}`;
    const browserResult = await WebBrowser.openAuthSessionAsync(authUrl, redirectUri);
    if (browserResult.type !== 'success') throw new Error('Social sign-in was cancelled.');
    const code = new URL(browserResult.url).searchParams.get('code');
    if (!code) throw new Error('Social sign-in did not return a secure app code. Please try again.');
    const exchanged = await apiRequest<AuthResponse & { verification_required?: boolean }>('/api/mobile/auth/social/exchange', {
      method: 'POST', body: JSON.stringify({ code }),
    });
    if (exchanged.verification_required) {
      return { verification_required: true, needs_phone: true, social_token: exchanged.token, challenge_token: null, phone: '', message: 'Add and verify your mobile number to finish signing in.', sms_sent: false } as SocialPhoneRequired;
    }
    return saveSession(exchanged);
  }, [saveSession]);

  const connectGoogleCalendar = useCallback(async () => {
    if (!token || !user) throw new Error('Sign in before connecting Google Calendar.');
    const redirectUri = Linking.createURL('oauth');
    const authUrl = `${API_BASE_URL}/auth/google/redirect?mobile=1&calendar=1&link_user_id=${user.id}`;
    const browserResult = await WebBrowser.openAuthSessionAsync(authUrl, redirectUri);
    if (browserResult.type !== 'success') throw new Error('Google Calendar connection was cancelled.');
    const code = new URL(browserResult.url).searchParams.get('code');
    if (!code) throw new Error('Google did not return a secure Calendar connection code. Please try again.');
    return apiRequest<{ connected: boolean; message: string }>('/api/mobile/auth/calendar/exchange', {
      method: 'POST', body: JSON.stringify({ code }),
    }, token);
  }, [token, user]);

  const disconnectGoogleCalendar = useCallback(() => {
    if (!token) throw new Error('Sign in before disconnecting Google Calendar.');
    return apiRequest<{ connected: boolean; message: string }>('/api/mobile/auth/calendar', { method: 'DELETE' }, token);
  }, [token]);

  const signUp = useCallback(async (details: Record<string, string>) => {
    const response = await apiRequest<AuthResponse | PhoneVerificationRequired>('/api/mobile/auth/register', {
      method: 'POST', body: JSON.stringify(details),
    });
    return 'verification_required' in response ? response : saveSession(response);
  }, [saveSession]);

  const updateUser = useCallback((nextUser: LocalProUser) => {
    setUser(nextUser);
    void storeCachedUser(nextUser);
  }, []);

  const verifyPhone = useCallback(async (challengeToken: string, code: string) => {
    const response = await apiRequest<AuthResponse | PhoneChangeVerified>('/api/mobile/auth/verify-phone', {
      method: 'POST', body: JSON.stringify({ challenge_token: challengeToken, code }),
    });
    if ('token' in response) return saveSession(response);
    updateUser(response.user);
    return response;
  }, [saveSession, updateUser]);

  const resendPhoneCode = useCallback((challengeToken: string) =>
    apiRequest<{ message: string }>('/api/mobile/auth/resend-phone', {
      method: 'POST', body: JSON.stringify({ challenge_token: challengeToken }),
    }), []);

  const changePendingPhone = useCallback((challengeToken: string, phone: string) =>
    apiRequest<{ message: string; challenge_token: string; phone: string; sms_sent: boolean }>('/api/mobile/auth/change-phone', {
      method: 'POST', body: JSON.stringify({ challenge_token: challengeToken, phone }),
    }), []);

  const signOut = useCallback(async () => {
    if (token) {
      const pushToken = await readPushToken().catch(() => null);
      if (pushToken) {
        try { await apiRequest('/api/mobile/notifications/push-token', { method: 'DELETE', body: JSON.stringify({ token: pushToken }) }, token); } catch { /* Clear local credentials even when push cleanup cannot reach the server. */ }
      }
      try { await apiRequest('/api/mobile/auth/logout', { method: 'POST' }, token); } catch { /* Clear local credentials even if the server is offline. */ }
    }
    await Promise.all([storePushToken(null), storeToken(null), storeCachedUser(null)]);
    setToken(null);
    setUser(null);
  }, [token]);

  const value = useMemo(() => ({ user, token, loading, signIn, signInWithSocial, connectGoogleCalendar, disconnectGoogleCalendar, signUp, verifyPhone, resendPhoneCode, changePendingPhone, signOut, updateUser }), [user, token, loading, signIn, signInWithSocial, connectGoogleCalendar, disconnectGoogleCalendar, signUp, verifyPhone, resendPhoneCode, changePendingPhone, signOut, updateUser]);
  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>;
}

export function useAuth() {
  const context = useContext(AuthContext);
  if (!context) throw new Error('useAuth must be used inside AuthProvider.');
  return context;
}
