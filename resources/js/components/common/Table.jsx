import React from 'react';
import { cn } from '../../lib/utils';

function SkeletonRows({ cols }) {
    const widths = ['w-3/4', 'w-1/2', 'w-2/3', 'w-5/6', 'w-1/3'];
    return Array.from({ length: 5 }).map((_, r) => (
        <tr key={r}>
            {Array.from({ length: cols }).map((__, c) => (
                <td key={c} className="py-4 px-4">
                    <div className={cn('h-3.5 skeleton', widths[(r + c) % widths.length])} />
                </td>
            ))}
        </tr>
    ));
}

export default function Table({ 
    headers,
    columns,
    data,
    keyExtractor,
    children, 
    footer = null,
    loading = false, 
    emptyMessage = 'No records found.', 
    emptyIcon: EmptyIcon,
    className = '' 
}) {
    // Normalize headers: support both `columns` prop and `headers` prop
    let tableHeaders = [];
    if (Array.isArray(columns) && columns.length > 0) {
        tableHeaders = columns.map(col => ({
            label: col.header || col.label || '',
            className: cn(
                col.align === 'right' ? 'text-right' : (col.align === 'center' ? 'text-center' : 'text-left'),
                col.className
            )
        }));
    } else if (Array.isArray(headers) && headers.length > 0) {
        tableHeaders = headers.map(h => typeof h === 'string' ? { label: h } : h);
    }

    const safeData = Array.isArray(data) ? data : (data?.data && Array.isArray(data.data) ? data.data : []);

    const EmptyState = (
        <tr>
            <td colSpan={tableHeaders.length || 1} className="py-16 text-center">
                {EmptyIcon && (
                    <div className="w-12 h-12 rounded-full bg-stone-100 text-stone-400 flex items-center justify-center mx-auto mb-3">
                        <EmptyIcon className="w-6 h-6" />
                    </div>
                )}
                <p className="font-medium text-stone-600">{emptyMessage}</p>
            </td>
        </tr>
    );

    return (
        <div className={cn('bg-white rounded-2xl border border-stone-200 shadow-xs overflow-hidden', className)}>
            <div className="overflow-x-auto">
                <table className="w-full text-left border-collapse text-xs">
                    {tableHeaders.length > 0 && (
                        <thead>
                            <tr className="border-b border-stone-200 bg-stone-50 text-[11px] uppercase tracking-wider font-semibold text-stone-500">
                                {tableHeaders.map((h, idx) => (
                                    <th key={idx} scope="col" className={cn('py-3 px-4 whitespace-nowrap', h.className)}>
                                        {h.label}
                                    </th>
                                ))}
                            </tr>
                        </thead>
                    )}
                    <tbody className="divide-y divide-stone-100 text-stone-700">
                        {loading ? (
                            <SkeletonRows cols={tableHeaders.length || 4} />
                        ) : columns && safeData.length === 0 ? (
                            EmptyState
                        ) : columns && safeData.length > 0 ? (
                            safeData.map((item, rowIdx) => {
                                const key = keyExtractor ? keyExtractor(item) : (item.id ?? rowIdx);
                                return (
                                    <tr key={key} className="hover:bg-brand-50/40 transition-colors">
                                        {columns.map((col, colIdx) => (
                                            <td 
                                                key={colIdx} 
                                                className={cn(
                                                    'py-3.5 px-4 align-middle',
                                                    col.align === 'right' ? 'text-right' : (col.align === 'center' ? 'text-center' : 'text-left'),
                                                    col.cellClassName
                                                )}
                                            >
                                                {col.render ? col.render(item, rowIdx) : (item[col.accessor] ?? null)}
                                            </td>
                                        ))}
                                    </tr>
                                );
                            })
                        ) : !children || React.Children.count(children) === 0 ? (
                            EmptyState
                        ) : (
                            children
                        )}
                    </tbody>
                </table>
            </div>
            {footer}
        </div>
    );
}
