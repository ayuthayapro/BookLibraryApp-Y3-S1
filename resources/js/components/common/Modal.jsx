import React, { useEffect } from 'react';
import { createPortal } from 'react-dom';
import { X } from 'lucide-react';
import { cn } from '../../lib/utils';

export default function Modal({ isOpen, onClose, title, description, children, maxWidth = 'max-w-lg' }) {
    // Esc closes the dialog
    useEffect(() => {
        if (!isOpen) return;
        const onKey = (e) => { if (e.key === 'Escape') onClose?.(); };
        window.addEventListener('keydown', onKey);
        return () => window.removeEventListener('keydown', onKey);
    }, [isOpen, onClose]);

    if (!isOpen) return null;

    return createPortal(
        <div
            className="fixed inset-0 z-50 flex items-end sm:items-center justify-center bg-stone-950/55 backdrop-blur-xs p-0 sm:p-4 animate-in fade-in"
            onMouseDown={(e) => { if (e.target === e.currentTarget) onClose?.(); }}
        >
            <div
                role="dialog"
                aria-modal="true"
                aria-label={typeof title === 'string' ? title : undefined}
                className={cn(
                    'bg-white w-full flex flex-col max-h-[92vh] shadow-2xl overflow-hidden relative',
                    'rounded-t-3xl sm:rounded-2xl animate-in zoom-in-95',
                    maxWidth
                )}
            >
                <div className="px-6 py-4 border-b border-stone-200 flex items-start justify-between gap-4 shrink-0 bg-stone-50/60">
                    <div className="min-w-0">
                        <h3 className="font-semibold text-stone-900 text-lg leading-snug">{title}</h3>
                        {description && (
                            <p className="text-xs text-stone-500 mt-0.5">{description}</p>
                        )}
                    </div>
                    <button
                        onClick={onClose}
                        aria-label="Close dialog"
                        className="p-1.5 -mr-1.5 rounded-lg text-stone-400 hover:text-stone-700 hover:bg-stone-200/60 transition-colors shrink-0"
                    >
                        <X className="w-5 h-5" />
                    </button>
                </div>

                <div className="p-6 overflow-y-auto">
                    {children}
                </div>
            </div>
        </div>,
        document.body
    );
}
