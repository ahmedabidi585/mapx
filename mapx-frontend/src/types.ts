export type Role = 'customer' | 'admin' | 'technician';

export interface User {
  id: number;
  name: string;
  email: string;
  role: Role;
  can_view_token_cost?: boolean;
  created_at?: string;
}

export interface TechnicianOption {
  id: number;
  name: string;
  email: string;
  can_view_token_cost?: boolean;
}

export interface Wallet {
  id: number;
  user_id: number;
  balance: number;
  reserved_balance: number;
  total_purchased: number;
  total_spent: number;
  total_tokens?: number;
  currency?: string;
  expiration_enabled?: boolean;
  user?: { id: number; name: string; email: string; role: Role; created_at?: string } | null;
  created_at?: string;
  updated_at?: string;
}

export type TransactionType =
  | 'PURCHASE'
  | 'RESERVATION'
  | 'DEBIT'
  | 'RELEASE'
  | 'REFUND'
  | 'ADMIN_CREDIT'
  | 'ADMIN_DEBIT'
  | 'BONUS';

export interface WalletTransaction {
  id: number;
  wallet_id: number;
  type: TransactionType;
  amount: number;
  balance_before: number;
  balance_after: number;
  reserved_before?: number;
  reserved_after?: number;
  description: string | null;
  idempotency_key: string;
  reference_type: string | null;
  reference_id: number | null;
  performed_by: number | null;
  performer?: { id: number; name: string } | null;
  wallet?: { id: number; user?: { id: number; name: string; email: string } | null } | null;
  created_at: string;
}

export interface TokenPackage {
  id: number;
  name: string;
  description: string | null;
  price: number;
  token_amount: number;
  bonus_tokens: number;
  total_tokens: number;
  currency: string;
  is_active?: boolean;
  created_at?: string;
}

export interface TokenPurchase {
  id: number;
  user_id: number;
  token_package_id: number;
  payment_reference: string;
  provider: string;
  status: 'PENDING' | 'SUCCEEDED' | 'FAILED';
  price: number;
  currency: string;
  token_amount: number;
  bonus_tokens: number;
  total_tokens: number;
  checkout_url: string | null;
  idempotency_key: string;
  created_at: string;
  package?: TokenPackage | null;
  invoice?: Invoice | null;
  user?: { id: number; name: string; email: string };
}

export interface Invoice {
  id: number;
  token_purchase_id: number;
  invoice_number: string;
  amount: number;
  currency: string;
  tokens: number;
  issued_at: string;
}

export interface Service {
  id: number;
  name: string;
  slug: string;
  description: string | null;
  category: string | null;
  token_price: number;
  is_active?: boolean;
  is_custom: boolean;
}

export interface CustomQuotation {
  id: number;
  user_id: number;
  service_name: string;
  description: string | null;
  token_price: number;
  status: string;
  created_at: string;
}

export type OrderStatus = 'PENDING' | 'ASSIGNED' | 'PROCESSING' | 'COMPLETED' | 'REJECTED' | 'CANCELLED';
export type OrderPaymentStatus = 'PENDING' | 'UNPAID' | 'RESERVED' | 'DEBITED' | 'RELEASED';

export interface OrderMessage {
  id: number;
  order_id: number;
  user_id: number;
  message: string;
  created_at: string;
  user?: { id: number; name: string; role: Role };
}

export interface Order {
  id: number;
  user_id: number;
  service_id: number | null;
  custom_quotation_id: number | null;
  assigned_to: number | null;
  status: OrderStatus;
  payment_status: OrderPaymentStatus;
  token_cost?: number;
  reserved_tokens?: number;
  can_see_token_cost?: boolean;
  can_work?: boolean;
  vehicle_info: string | null;
  ecu_type: string | null;
  notes: string | null;
  has_original_file?: boolean;
  original_filename?: string | null;
  original_file_size?: number | null;
  original_file_mime?: string | null;
  original_file_sha256?: string | null;
  original_file_uploaded_at?: string | null;
  has_result_file?: boolean;
  result_filename?: string | null;
  result_file_size?: number | null;
  result_file_mime?: string | null;
  result_file_sha256?: string | null;
  result_file_uploaded_at?: string | null;
  rejection_reason: string | null;
  technical_notes?: string | null;
  completion_notes?: string | null;
  completed_at?: string | null;
  delivered_at?: string | null;
  created_at: string;
  updated_at?: string;
  user?: { id: number; name: string; email: string; created_at?: string };
  service?: Service | null;
  customQuotation?: CustomQuotation | null;
  technician?: { id: number; name: string; email?: string } | null;
  delivered_by?: { id: number; name: string } | null;
  messages?: OrderMessage[];
  audit_logs?: AuditLog[];
}

export interface FileConfig {
  max_size_kb: number;
  max_size_bytes: number;
  allowed_extensions: string[];
  signed_url_ttl_minutes: number;
}

export interface AppNotification {
  id: string;
  type: string;
  data: {
    type?: string;
    title?: string;
    message?: string;
    order_id?: number;
    status?: string;
    result_filename?: string;
    [key: string]: unknown;
  };
  read_at: string | null;
  created_at: string;
}

export interface Quote {
  token_cost: number;
  available_tokens: number;
  estimated_remaining: number;
  sufficient: boolean;
  service?: Service | null;
  custom_quotation?: CustomQuotation | null;
}

export interface Paginated<T> {
  data: T[];
  current_page: number;
  last_page: number;
  per_page: number;
  total: number;
}

export interface AdminStats {
  total_tokens_sold: number;
  total_tokens_spent: number;
  total_tokens_reserved: number;
  total_tokens_in_wallets: number;
  total_tokens_available: number;
  revenue: number;
  currency: string;
  pending_payments_count: number;
  most_purchased_packages: Array<{ id: number; name: string; purchases_count: number; tokens_sold: number }>;
  most_used_services: Array<{ id: number; name: string; token_price: number; orders_count: number; tokens_spent: number }>;
}

export interface AuditLog {
  id: number;
  actor_id: number | null;
  action: string;
  subject_type: string | null;
  subject_id: number | null;
  reason: string | null;
  metadata: Record<string, unknown> | null;
  created_at: string;
  actor?: { id: number; name: string; email?: string; role?: Role } | null;
}
