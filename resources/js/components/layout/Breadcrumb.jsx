import React from 'react';
import { ChevronRight } from 'lucide-react';

export default function Breadcrumb({ items = [] }) {
    return (
        <nav aria-label="Breadcrumb" className="flex items-center gap-1 text-xs text-stone-400 font-medium">
            <span className="text-stone-500">Admin</span>

            {items.map((item, idx) => (
                <React.Fragment key={idx}>
                    <ChevronRight className="w-3 h-3 text-stone-300" />
                    <span
                        aria-current={idx === items.length - 1 ? 'page' : undefined}
                        className={idx === items.length - 1 ? 'text-brand-700 font-semibold capitalize' : 'text-stone-500 capitalize'}
                    >
                        {item}
                    </span>
                </React.Fragment>
            ))}
        </nav>
    );
}
