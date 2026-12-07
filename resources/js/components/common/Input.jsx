import React, { useId } from 'react';
import { cn } from '../../lib/utils';

export default function Input({ label, error, icon: Icon, className = '', id, ...props }) {
    const autoId = useId();
    const inputId = id || autoId;

    return (
        <div className="w-full">
            {label && (
                <label htmlFor={inputId} className="block text-xs font-semibold text-stone-700 mb-1.5">
                    {label}
                </label>
            )}
            <div className="relative">
                {Icon && (
                    <Icon className="w-4 h-4 text-stone-400 absolute left-3.5 top-1/2 -translate-y-1/2 pointer-events-none" />
                )}
                <input
                    id={inputId}
                    aria-invalid={error ? true : undefined}
                    className={cn(
                        'w-full min-h-10 py-2 text-sm bg-white border rounded-xl transition-colors focus:outline-hidden',
                        Icon ? 'pl-10 pr-3.5' : 'px-3.5',
                        error ? 'border-rose-400 focus:border-rose-500 bg-rose-50/30' : 'border-stone-300 hover:border-stone-400 focus:border-brand-500',
                        className
                    )}
                    {...props}
                />
            </div>
            {error && (
                <p role="alert" className="mt-1.5 text-xs text-rose-600 font-medium">{error}</p>
            )}
        </div>
    );
}
