import { useCallback, useEffect, useRef, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { Bell, CheckCheck } from 'lucide-react';
import { get, post } from '../api';
import type { AppNotification } from '../types';
import { formatDate } from './ui';

export function NotificationBell() {
  const navigate = useNavigate();
  const [open, setOpen] = useState(false);
  const [items, setItems] = useState<AppNotification[]>([]);
  const [unread, setUnread] = useState(0);
  const wrapperRef = useRef<HTMLDivElement | null>(null);

  const load = useCallback(async () => {
    try {
      const res = await get<{ data: AppNotification[]; unread_count: number }>('/notifications');
      setItems(res.data);
      setUnread(res.unread_count);
    } catch {
      // Non-critical polling error
    }
  }, []);

  useEffect(() => {
    void load();
    const timer = window.setInterval(() => void load(), 30000);
    return () => window.clearInterval(timer);
  }, [load]);

  useEffect(() => {
    const onOutside = (e: MouseEvent) => {
      if (wrapperRef.current && !wrapperRef.current.contains(e.target as Node)) {
        setOpen(false);
      }
    };
    document.addEventListener('mousedown', onOutside);
    return () => document.removeEventListener('mousedown', onOutside);
  }, []);

  const markRead = async (n: AppNotification) => {
    if (!n.read_at) {
      await post(`/notifications/${n.id}/read`).catch(() => {});
      void load();
    }
    setOpen(false);
    if (n.data.order_id) {
      navigate(`/orders/${n.data.order_id}`);
    }
  };

  const markAllRead = async () => {
    await post('/notifications/read-all').catch(() => {});
    void load();
  };

  return (
    <div className="notif-wrap" ref={wrapperRef}>
      <button
        type="button"
        className="btn btn-ghost icon-btn notif-trigger"
        title="Notifications"
        onClick={() => { setOpen((v) => !v); if (!open) void load(); }}
      >
        <Bell size={18} />
        {unread > 0 && <span className="notif-dot">{unread > 9 ? '9+' : unread}</span>}
      </button>

      {open && (
        <div className="notif-dropdown">
          <div className="notif-head">
            <strong>Notifications</strong>
            {unread > 0 && (
              <button type="button" className="link-btn small" onClick={() => void markAllRead()}>
                <CheckCheck size={14} /> Mark all read
              </button>
            )}
          </div>
          <div className="notif-list">
            {items.length === 0 ? (
              <div className="notif-empty">No notifications yet.</div>
            ) : (
              items.slice(0, 12).map((n) => (
                <button
                  key={n.id}
                  type="button"
                  className={`notif-item ${n.read_at ? '' : 'unread'}`}
                  onClick={() => void markRead(n)}
                >
                  <div className="notif-item-title">{n.data.title ?? 'MAP X update'}</div>
                  <div className="notif-item-msg">{n.data.message ?? ''}</div>
                  <div className="notif-item-time">{formatDate(n.created_at)}</div>
                </button>
              ))
            )}
          </div>
        </div>
      )}
    </div>
  );
}
