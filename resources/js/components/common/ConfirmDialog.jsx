import React, { useEffect } from 'react';
import { createPortal } from 'react-dom';
import { AlertTriangle, X } from 'lucide-react';
import Button from './Button';

export default function ConfirmDialog({ 
    isOpen, 
    onClose, 
    onConfirm, 
    title = 'Confirm Action', 
    message = 'Are you sure you want to proceed?', 
    confirmText = 'Confirm', 
    variant = 'danger',
    loading = false 
}) {
    useEffect(() => {
        if (!isOpen) return;
        const onKey = (e) => { if (e.key === 'Escape') onClose?.(); };
        window.addEventListener('keydown', onKey);
        return () => window.removeEventListener('keydown', onKey);
    }, [isOpen, onClose]);

    if (!isOpen) return null;

    return createPortal(
        <div
            className="fixed inset-0 z-50 flex items-center justify-center bg-stone-950/55 backdrop-blur-xs p-4 animate-in fade-in"
            onMouseDown={(e) => { if (e.target === e.currentTarget) onClose?.(); }}
        >
            <div
                role="alertdialog"
                aria-modal="true"
                aria-label={title}
                className="bg-white rounded-2xl shadow-2xl max-w-md w-full relative overflow-hidden animate-in zoom-in-95"
            >
                <button
                    onClick={onClose}
                    aria-label="Close dialog"
                    className="absolute top-4 right-4 p-1 rounded-lg text-stone-400 hover:text-stone-700 hover:bg-stone-100"
                >
                    <X className="w-5 h-5" />
                </button>

                <div className="p-6 flex items-start gap-4">
                    <div className={`w-11 h-11 rounded-full flex items-center justify-center shrink-0 ${
                        variant === 'danger' ? 'bg-rose-100 text-rose-600' : 'bg-brand-100 text-brand-700'
                    }`}>
                        <AlertTriangle className="w-5 h-5" />
                    </div>
                    <div className="pr-6">
                        <h4 className="font-semibold text-stone-900 text-lg leading-snug font-display">{title}</h4>
                        <p className="text-sm text-stone-600 mt-1.5 leading-relaxed">{message}</p>
                    </div>
                </div>

                <div className="px-6 py-4 bg-stone-50 border-t border-stone-200 flex justify-end gap-2.5">
                    <Button variant="outline" size="sm" onClick={onClose} disabled={loading}>
                        Cancel
                    </Button>
                    <Button variant={variant} size="sm" onClick={onConfirm} loading={loading}>
                        {confirmText}
                    </Button>
                </div>
            </div>
        </div>,
        document.body
    );
}
