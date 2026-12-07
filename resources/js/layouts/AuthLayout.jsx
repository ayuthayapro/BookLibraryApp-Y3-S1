import React from 'react';
import { Library, ScanBarcode, ClipboardList, BellRing } from 'lucide-react';

const features = [
    { icon: ClipboardList, text: 'Catalogue titles, categories and every physical copy' },
    { icon: ScanBarcode, text: 'Check books out and in with a barcode scan' },
    { icon: BellRing, text: 'Track overdue loans and export circulation reports' },
];

// A row of "book spines" — pure CSS decoration for the brand panel
const spines = [
    ['h-24', 'bg-brand-700'], ['h-32', 'bg-brass-400'], ['h-20', 'bg-brand-500'], ['h-28', 'bg-stone-200'],
    ['h-36', 'bg-brand-600'], ['h-24', 'bg-brass-500'], ['h-32', 'bg-brand-800'], ['h-20', 'bg-stone-300'],
    ['h-28', 'bg-brand-500'], ['h-36', 'bg-brass-400'], ['h-24', 'bg-brand-700'],
];

export default function AuthLayout({ children }) {
    return (
        <div className="min-h-screen bg-stone-50 lg:grid lg:grid-cols-[1.05fr_1fr]">
            {/* Brand panel */}
            <aside className="hidden lg:flex flex-col justify-between bg-brand-950 text-white p-12 xl:p-16 relative overflow-hidden">
                <div className="flex items-center gap-3">
                    <div className="w-10 h-10 rounded-lg bg-brand-600 ring-1 ring-white/15 flex items-center justify-center">
                        <Library className="w-5 h-5" />
                    </div>
                    <span className="font-display text-xl font-semibold tracking-tight">BookLibrary</span>
                </div>

                <div className="max-w-md">
                    <h2 className="font-display text-4xl xl:text-5xl font-semibold leading-[1.1] tracking-tight">
                        Every shelf, <span className="text-brass-400">accounted for.</span>
                    </h2>
                    <p className="mt-5 text-stone-300 text-base leading-relaxed">
                        The administration portal for your library’s catalog, circulation desk and members.
                    </p>
                    <ul className="mt-8 space-y-4">
                        {features.map(({ icon: Icon, text }) => (
                            <li key={text} className="flex items-start gap-3 text-sm text-stone-300">
                                <span className="mt-0.5 w-8 h-8 rounded-lg bg-white/8 ring-1 ring-white/10 flex items-center justify-center shrink-0">
                                    <Icon className="w-4 h-4 text-brass-400" />
                                </span>
                                <span className="pt-1.5">{text}</span>
                            </li>
                        ))}
                    </ul>
                </div>

                <div aria-hidden="true" className="flex items-end gap-1.5 -mb-12 -mx-2 opacity-90">
                    {spines.map(([h, color], i) => (
                        <div key={i} className={`${h} ${color} w-8 xl:w-10 rounded-t-sm shadow-md`} />
                    ))}
                    <div className="flex-1 h-1.5 bg-stone-300/40 rounded-sm" />
                </div>
            </aside>

            {/* Form panel */}
            <main className="flex items-center justify-center p-5 sm:p-10 min-h-screen lg:min-h-0">
                <div className="w-full max-w-md">
                    <div className="lg:hidden flex items-center gap-3 mb-8">
                        <div className="w-10 h-10 rounded-lg bg-brand-700 text-white flex items-center justify-center">
                            <Library className="w-5 h-5" />
                        </div>
                        <span className="font-display text-xl font-semibold tracking-tight text-stone-900">BookLibrary</span>
                    </div>
                    {children}
                </div>
            </main>
        </div>
    );
}
