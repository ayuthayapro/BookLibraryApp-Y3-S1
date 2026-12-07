import React from 'react';
import { cn } from '../../lib/utils';
import { RefreshCw } from 'lucide-react';

export default function Button({ 
    children, 
    variant = 'primary', 
    size = 'md', 
    loading = false, 
    disabled = false, 
    icon: Icon, 
    className = '', 
    ...props 
}) {
    const variants = {
        primary: 'bg-brand-600 hover:bg-brand-700 active:bg-brand-800 text-white shadow-xs disabled:opacity-50 disabled:hover:bg-brand-600',
        secondary: 'bg-stone-100 hover:bg-stone-200 text-stone-800 disabled:opacity-50',
        outline: 'border border-stone-300 bg-white hover:bg-stone-50 hover:border-stone-400 text-stone-700 shadow-2xs disabled:opacity-50',
        danger: 'bg-rose-600 hover:bg-rose-700 active:bg-rose-800 text-white shadow-xs disabled:opacity-50',
        success: 'bg-emerald-600 hover:bg-emerald-700 active:bg-emerald-800 text-white shadow-xs disabled:opacity-50',
        ghost: 'hover:bg-stone-100 text-stone-600 hover:text-stone-900 disabled:opacity-50',
    };

    const sizes = {
        sm: 'px-3 py-1.5 text-xs rounded-lg min-h-8',
        md: 'px-4 py-2 text-xs font-semibold rounded-xl min-h-10',
        lg: 'px-5 py-2.5 text-sm font-semibold rounded-xl min-h-11',
    };

    return (
        <button
            disabled={disabled || loading}
            aria-busy={loading || undefined}
            className={cn(
                'inline-flex items-center justify-center gap-2 font-semibold transition select-none active:scale-[0.98]',
                variants[variant] || variants.primary,
                sizes[size] || sizes.md,
                className
            )}
            {...props}
        >
            {loading ? (
                <RefreshCw className="w-3.5 h-3.5 animate-spin" />
            ) : Icon ? (
                <Icon className="w-3.5 h-3.5 shrink-0" />
            ) : null}
            <span>{children}</span>
        </button>
    );
}
