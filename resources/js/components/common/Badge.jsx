import React from 'react';
import { cn } from '../../lib/utils';

export default function Badge({ children, variant = 'default', size = 'sm', className = '' }) {
    const variants = {
        default: 'bg-[var(--color-surface-muted)] text-[var(--color-text-secondary)] border-[var(--color-border-subtle)]',
        primary: 'bg-[var(--color-primary-soft)] text-[var(--color-on-primary-soft)] border-brand-200',
        info: 'bg-[var(--color-info-soft)] text-[var(--color-on-info-soft)] border-brand-200/60',
        accent: 'bg-[var(--color-accent-soft)] text-[var(--color-on-accent-soft)] border-transparent',
        success: 'bg-[var(--color-success-soft)] text-[var(--color-on-success-soft)] border-emerald-200',
        warning: 'bg-amber-50 text-amber-800 border-amber-200',
        danger: 'bg-[var(--color-error-soft)] text-[var(--color-on-error-soft)] border-[var(--color-error-border-soft)]',
        purple: 'bg-[var(--color-primary-soft)] text-[var(--color-on-primary-soft)] border-brand-200',
    };

    const sizes = {
        xs: 'px-2 py-0.5 text-[11px]',
        sm: 'px-2.5 py-0.5 text-xs',
        md: 'px-3 py-1 text-xs',
    };

    return (
        <span className={cn(
            'inline-flex items-center gap-1 font-semibold rounded-full border whitespace-nowrap',
            variants[variant] || variants.default,
            sizes[size] || sizes.sm,
            className
        )}>
            {children}
        </span>
    );
}
