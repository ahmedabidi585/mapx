import { BrowserRouter, Navigate, Route, Routes } from 'react-router-dom';
import { AuthProvider, useAuth } from './context/AuthContext';
import { Layout } from './components/Layout';
import { HomePage } from './pages/HomePage';
import { LoginPage } from './pages/LoginPage';
import { DashboardPage } from './pages/DashboardPage';
import { WalletPage } from './pages/WalletPage';
import { OrderWizardPage } from './pages/OrderWizardPage';
import { OrdersPage } from './pages/OrdersPage';
import { OrderDetailPage } from './pages/OrderDetailPage';
import { MockCheckoutPage } from './pages/MockCheckoutPage';
import { AdminDashboardPage } from './pages/AdminDashboardPage';
import { TechnicianPage } from './pages/TechnicianPage';
import { SecurityPage } from './pages/SecurityPage';
import type { Role } from './types';

function Guard({ roles, children }: { roles?: Role[]; children: React.ReactNode }) {
  const { user, loading } = useAuth();
  if (loading) return <div className="loading-screen">Loading MAP X…</div>;
  if (!user) return <Navigate to="/login" replace />;
  if (roles && !roles.includes(user.role)) return <Navigate to="/dashboard" replace />;
  return <>{children}</>;
}

export default function App() {
  return (
    <BrowserRouter>
      <AuthProvider>
        <Routes>
          <Route path="/" element={<HomePage />} />
          <Route path="/login" element={<LoginPage />} />
          <Route path="/checkout/mock/:id" element={<Guard><MockCheckoutPage /></Guard>} />
          <Route element={<Guard><Layout /></Guard>}>
            <Route path="/dashboard" element={<DashboardPage />} />
            <Route path="/wallet" element={<Guard roles={['customer']}><WalletPage /></Guard>} />
            <Route path="/order/new" element={<Guard roles={['customer']}><OrderWizardPage /></Guard>} />
            <Route path="/orders" element={<OrdersPage />} />
            <Route path="/orders/:id" element={<OrderDetailPage />} />
            <Route path="/technician" element={<Guard roles={['technician']}><TechnicianPage /></Guard>} />
            <Route path="/admin" element={<Guard roles={['admin']}><AdminDashboardPage /></Guard>} />
            <Route path="/security" element={<SecurityPage />} />
          </Route>
          <Route path="*" element={<Navigate to="/" replace />} />
        </Routes>
      </AuthProvider>
    </BrowserRouter>
  );
}
