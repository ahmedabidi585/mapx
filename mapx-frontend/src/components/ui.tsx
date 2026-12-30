import type { ButtonHTMLAttributes, ReactNode } from 'react';

export function Card({ children, className = '' }: { children: ReactNode; className?: string }) {
  return <div className={`card ${className}`}>{children}</div>;
}

export function Button({
  children,
  variant = 'primary',
  full = false,
  className = '',
  ...props
}: ButtonHTMLAttributes<HTMLButtonElement> & {
  variant?: 'primary' | 'secondary' | 'ghost' | 'danger';
  full?: boolean;
}) {
  return <button className={`btn btn-${variant} ${full ? 'full' : ''} ${className}`} {...props}>{children}</button>;
}

const badgeLabels: Record<string, string> = {
  PENDING: 'Pending',
  SUCCEEDED: 'Paid',
  FAILED: 'Failed',
  RESERVED: 'Reserved',
  DEBITED: 'Debited',
  RELEASED: 'Released',
  UNPAID: 'Unpaid',
  ASSIGNED: 'Assigned',
  PROCESSING: 'Processing',
  COMPLETED: 'Completed',
  REJECTED: 'Rejected',
  CANCELLED: 'Cancelled',
  PURCHASE: 'Purchase',
  RESERVATION: 'Reservation',
  DEBIT: 'Service charge',
  REFUND: 'Refund',
  ADMIN_CREDIT: 'Admin credit',
  ADMIN_DEBIT: 'Admin debit',
  BONUS: 'Bonus',
};

export function Badge({ value }: { value: string }) {
  return <span className={`badge badge-${value.toLowerCase()}`}>{badgeLabels[value] ?? value}</span>;
}

export function Alert({ message, kind = 'error' }: { message: string | null; kind?: 'error' | 'success' | 'info' }) {
  if (!message) return null;
  return <div className={`alert alert-${kind}`} role="alert">{message}</div>;
}

export function EmptyState({ title, subtitle }: { title: string; subtitle?: string }) {
  return (
    <div className="empty-state">
      <strong>{title}</strong>
      {subtitle && <p>{subtitle}</p>}
    </div>
  );
}

export function formatDate(value?: string | null): string {
  if (!value) return '—';
  return new Date(value).toLocaleString(undefined, {
    year: 'numeric', month: 'short', day: 'numeric', hour: '2-digit', minute: '2-digit',
  });
}

export function Label({ children }: { children: ReactNode }) {
  return <label className="field-label">{children}</label>;
}
