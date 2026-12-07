import React from 'react';
import { CheckCircle2, AlertCircle, Info, X } from 'lucide-react';

export default function ToastContainer({ toasts = [], onRemove }) {
    if (!toasts.length) return null;

    return (
        <div
            role="status"
            aria-live="polite"
            className="fixed bottom-4 right-4 left-4 sm:left-auto z-[60] flex flex-col gap-2 sm:max-w-sm sm:w-full pointer-events-none"
        >
            {toasts.map((toast) => {
                const isSuccess = toast.type === 'success';
                const isError = toast.type === 'error';

                return (
                    <div
                        key={toast.id}
                        className={`pointer-events-auto flex items-start justify-between gap-3 pl-4 pr-2 py-3 rounded-xl shadow-xl border-l-4 border text-sm font-medium bg-white animate-in slide-in-from-bottom-5 fade-in ${
                            isSuccess
                                ? 'border-stone-200 border-l-emerald-500 text-stone-800'
                                : isError
                                ? 'border-stone-200 border-l-rose-500 text-stone-800'
                                : 'border-stone-200 border-l-brass-400 text-stone-800'
                        }`}
                    >
                        <div className="flex items-start gap-2.5">
                            {isSuccess && <CheckCircle2 className="w-[18px] h-[18px] text-emerald-600 shrink-0 mt-px" />}
                            {isError && <AlertCircle className="w-[18px] h-[18px] text-rose-600 shrink-0 mt-px" />}
                            {!isSuccess && !isError && <Info className="w-[18px] h-[18px] text-brass-500 shrink-0 mt-px" />}
                            <span className="leading-snug">{toast.message}</span>
                        </div>

                        <button
                            onClick={() => onRemove(toast.id)}
                            aria-label="Dismiss notification"
                            className="p-1.5 rounded-md text-stone-400 hover:text-stone-700 hover:bg-stone-100 transition-colors"
                        >
                            <X className="w-3.5 h-3.5" />
                        </button>
                    </div>
                );
            })}
        </div>
    );
}
