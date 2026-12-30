import { useRef, useState, type DragEvent } from 'react';
import { CheckCircle2, FileCode2, Trash2, UploadCloud } from 'lucide-react';
import { formatBytes } from '../api';
import type { FileConfig } from '../types';

const DEFAULT_EXTENSIONS = [
  'bin', 'ori', 'mod', 'ecu', 'hex', 's19', 'ols', 'kp', 'map', 'zip', 'rar', '7z', 'dat', 'fls', 'mpc', 'epr',
];
const DEFAULT_MAX_BYTES = 50 * 1024 * 1024;

interface FileDropzoneProps {
  file: File | null;
  onSelect: (file: File | null) => void;
  config?: FileConfig | null;
  progress?: number | null;
  disabled?: boolean;
  label?: string;
  hint?: string;
  error?: string | null;
  onError?: (msg: string | null) => void;
}

export function FileDropzone({
  file,
  onSelect,
  config,
  progress = null,
  disabled = false,
  label = 'Drop your ECU file here',
  hint,
  error,
  onError,
}: FileDropzoneProps) {
  const inputRef = useRef<HTMLInputElement | null>(null);
  const [dragging, setDragging] = useState(false);

  const allowedExtensions = config?.allowed_extensions ?? DEFAULT_EXTENSIONS;
  const maxBytes = config?.max_size_bytes ?? DEFAULT_MAX_BYTES;
  const maxMb = Math.round((maxBytes / (1024 * 1024)) * 10) / 10;

  const validateAndAccept = (candidate: File | null) => {
    if (!candidate) {
      onSelect(null);
      onError?.(null);
      return;
    }

    const ext = candidate.name.includes('.')
      ? candidate.name.split('.').pop()?.toLowerCase() ?? ''
      : '';

    if (!ext || !allowedExtensions.includes(ext)) {
      const msg = `Unsupported extension ".${ext || 'none'}". Allowed: ${allowedExtensions.map((e) => `.${e}`).join(', ')}`;
      onError?.(msg);
      return;
    }

    if (candidate.size <= 0) {
      onError?.('The selected file is empty.');
      return;
    }

    if (candidate.size > maxBytes) {
      onError?.(`File exceeds the maximum allowed size of ${maxMb} MB.`);
      return;
    }

    onError?.(null);
    onSelect(candidate);
  };

  const handleDrop = (e: DragEvent<HTMLDivElement>) => {
    e.preventDefault();
    e.stopPropagation();
    setDragging(false);
    if (disabled) return;
    const dropped = e.dataTransfer.files?.[0] ?? null;
    validateAndAccept(dropped);
  };

  return (
    <div className="dropzone-wrap">
      <div
        className={`dropzone ${dragging ? 'dragging' : ''} ${file ? 'has-file' : ''} ${disabled ? 'disabled' : ''}`}
        onDragOver={(e) => { e.preventDefault(); if (!disabled) setDragging(true); }}
        onDragLeave={() => setDragging(false)}
        onDrop={handleDrop}
        onClick={() => { if (!disabled) inputRef.current?.click(); }}
        role="button"
        tabIndex={disabled ? -1 : 0}
        onKeyDown={(e) => {
          if (!disabled && (e.key === 'Enter' || e.key === ' ')) {
            e.preventDefault();
            inputRef.current?.click();
          }
        }}
      >
        <input
          ref={inputRef}
          type="file"
          hidden
          disabled={disabled}
          accept={allowedExtensions.map((e) => `.${e}`).join(',')}
          onChange={(e) => {
            validateAndAccept(e.target.files?.[0] ?? null);
            e.target.value = '';
          }}
        />

        {file ? (
          <div className="dropzone-file" onClick={(e) => e.stopPropagation()}>
            <div className="dropzone-file-icon">
              <FileCode2 size={24} />
            </div>
            <div className="dropzone-file-info">
              <strong title={file.name}>{file.name}</strong>
              <span className="muted small">{formatBytes(file.size)} · Ready for secure private upload</span>
            </div>
            {progress === null && !disabled && (
              <div className="dropzone-file-actions">
                <button
                  type="button"
                  className="btn btn-secondary btn-sm"
                  onClick={() => inputRef.current?.click()}
                >
                  Change
                </button>
                <button
                  type="button"
                  className="btn btn-ghost"
                  title="Remove file"
                  onClick={() => validateAndAccept(null)}
                >
                  <Trash2 size={16} />
                </button>
              </div>
            )}
          </div>
        ) : (
          <div className="dropzone-empty">
            <div className="dropzone-icon">
              <UploadCloud size={28} />
            </div>
            <strong>{label}</strong>
            <span className="muted small">
              {hint ?? `Drag & drop or click to browse · Max ${maxMb} MB`}
            </span>
            <span className="dropzone-ext">
              {allowedExtensions.slice(0, 8).map((e) => `.${e}`).join('  ')}
              {allowedExtensions.length > 8 ? `  +${allowedExtensions.length - 8} more` : ''}
            </span>
            <button
              type="button"
              className="btn btn-secondary btn-sm"
              style={{ marginTop: 6 }}
              onClick={(e) => { e.stopPropagation(); inputRef.current?.click(); }}
            >
              Browse File
            </button>
          </div>
        )}
      </div>

      {progress !== null && (
        <div className="upload-progress">
          <div className="upload-progress-head">
            <span>
              {progress >= 100 ? (
                <><CheckCircle2 size={14} className="green-text" /> Upload complete</>
              ) : (
                `Uploading securely to private storage…`
              )}
            </span>
            <strong>{progress}%</strong>
          </div>
          <div className="progress-track">
            <div className="progress-fill" style={{ width: `${progress}%` }} />
          </div>
        </div>
      )}

      {error && <p className="dropzone-error">{error}</p>}
    </div>
  );
}
