import { createContext, useCallback, useContext, useEffect, useState, type ReactNode } from 'react';
import { get, getToken, post, setToken } from '../api';
import type { User, Wallet } from '../types';

interface AuthContextValue {
  user: User | null;
  wallet: Wallet | null;
  loading: boolean;
  login: (email: string, password: string) => Promise<void>;
  register: (name: string, email: string, password: string) => Promise<void>;
  logout: () => Promise<void>;
  refreshWallet: () => Promise<void>;
  refreshSession: () => Promise<void>;
}

const AuthContext = createContext<AuthContextValue | null>(null);

interface AuthResponse {
  token: string;
  user: User;
  wallet: Wallet;
}

export function AuthProvider({ children }: { children: ReactNode }) {
  const [user, setUser] = useState<User | null>(null);
  const [wallet, setWallet] = useState<Wallet | null>(null);
  const [loading, setLoading] = useState(true);

  const refreshWallet = useCallback(async () => {
    if (!getToken()) return;
    const result = await get<{ data: Wallet }>('/wallet');
    setWallet(result.data);
  }, []);

  const refreshSession = useCallback(async () => {
    if (!getToken()) {
      setUser(null);
      setWallet(null);
      setLoading(false);
      return;
    }
    try {
      const result = await get<{ user: User; wallet: Wallet }>('/auth/me');
      setUser(result.user);
      setWallet(result.wallet);
    } catch {
      setToken(null);
      setUser(null);
      setWallet(null);
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    void refreshSession();
  }, [refreshSession]);

  const applyAuth = (result: AuthResponse) => {
    setToken(result.token);
    setUser(result.user);
    setWallet(result.wallet);
  };

  const login = async (email: string, password: string) => {
    applyAuth(await post<AuthResponse>('/auth/login', { email, password }));
  };

  const register = async (name: string, email: string, password: string) => {
    applyAuth(await post<AuthResponse>('/auth/register', {
      name,
      email,
      password,
      password_confirmation: password,
    }));
  };

  const logout = async () => {
    try {
      await post('/auth/logout');
    } catch {
      // Ignore network errors; always clear local session.
    }
    setToken(null);
    setUser(null);
    setWallet(null);
  };

  return (
    <AuthContext.Provider value={{ user, wallet, loading, login, register, logout, refreshWallet, refreshSession }}>
      {children}
    </AuthContext.Provider>
  );
}

export function useAuth(): AuthContextValue {
  const ctx = useContext(AuthContext);
  if (!ctx) throw new Error('useAuth must be used within AuthProvider');
  return ctx;
}
