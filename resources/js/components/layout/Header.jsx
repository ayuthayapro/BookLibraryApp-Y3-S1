import React, { useState } from 'react';
import { 
    Plus, 
    LogOut, 
    Menu, 
    Barcode
} from 'lucide-react';
import Breadcrumb from './Breadcrumb';
import { useAuth } from '../../app/AuthContext';

export default function Header({ 
    activeTab, 
    onQuickAddBook, 
    onQuickScanBarcode,
    onToggleMobileSidebar
}) {
    const { user, isAdmin, logout } = useAuth();
    const [dropdownOpen, setDropdownOpen] = useState(false);

    const tabTitles = {
        dashboard: 'Analytics & Dashboard',
        books: 'Books Catalog Management',
        categories: 'Categories & Classification',
        inventory: 'Physical Copies & Stock',
        barcodes: 'Barcode Scanner & Labels',
        borrowing: 'Borrowing & Circulation Desk',
        overdue: 'Overdue Books Tracking',
        members: 'User & Member Accounts',
        administrators: 'Super-Admin Roles & Permissions',
        google: 'Google Books Online Sync',
        ai: 'Gemini AI Assistant & Tools',
        reports: 'Circulation & Inventory Reports',
    };

    return (
        <header className="h-16 bg-[var(--color-header-translucent)] backdrop-blur-md border-b border-[var(--color-border-subtle)] sticky top-0 z-20 px-4 sm:px-6 lg:px-8 flex items-center justify-between gap-4">
            {/* Left: mobile menu + title */}
            <div className="flex items-center gap-3 min-w-0">
                <button
                    onClick={onToggleMobileSidebar}
                    aria-label="Open navigation menu"
                    className="p-2 -ml-2 text-stone-600 hover:text-stone-900 hover:bg-stone-200/60 rounded-lg md:hidden"
                >
                    <Menu className="w-5 h-5" />
                </button>

                <div className="min-w-0">
                    <h1 className="text-base sm:text-lg font-semibold text-stone-900 leading-tight truncate">
                        {tabTitles[activeTab] || 'Library Administration'}
                    </h1>
                    <div className="hidden sm:block">
                        <Breadcrumb items={[activeTab]} />
                    </div>
                </div>
            </div>

            {/* Right: quick actions + user */}
            <div className="flex items-center gap-2 sm:gap-3 shrink-0">
                <div className="hidden xl:flex items-center gap-1.5 px-2.5 py-1 rounded-full text-stone-500 text-xs font-medium">
                    <span className="w-2 h-2 rounded-full bg-emerald-500"></span>
                    <span>API connected</span>
                </div>

                <button
                    onClick={onQuickScanBarcode}
                    title="Quick scan barcode"
                    className="hidden sm:flex items-center gap-1.5 px-3.5 min-h-10 rounded-xl border border-stone-300 bg-white text-xs font-semibold text-stone-700 hover:bg-stone-50 hover:border-stone-400 transition-colors shadow-2xs"
                >
                    <Barcode className="w-4 h-4 text-stone-500" />
                    <span>Scan</span>
                </button>

                <button
                    onClick={onQuickAddBook}
                    title="Add new book title"
                    className="flex items-center gap-1.5 px-3.5 min-h-10 rounded-xl bg-brand-600 hover:bg-brand-700 text-white text-xs font-semibold shadow-xs transition-colors"
                >
                    <Plus className="w-4 h-4" />
                    <span className="hidden sm:inline">Add Book</span>
                    <span className="sr-only sm:hidden">Add Book</span>
                </button>

                {user && (
                    <div className="relative">
                        <button
                            onClick={() => setDropdownOpen(!dropdownOpen)}
                            aria-haspopup="menu"
                            aria-expanded={dropdownOpen}
                            className="flex items-center gap-2.5 p-1 pr-2 rounded-full hover:bg-stone-200/60 transition-colors"
                        >
                            <div className="w-9 h-9 rounded-full bg-brand-700 text-white font-semibold text-sm flex items-center justify-center">
                                {user.name?.charAt(0).toUpperCase()}
                            </div>
                            <div className="hidden md:flex flex-col text-left">
                                <span className="text-xs font-semibold text-stone-900 leading-tight">{user.name}</span>
                                <span className="text-[11px] text-stone-500 font-medium">
                                    {isAdmin ? 'Super Admin' : 'Staff'}
                                </span>
                            </div>
                        </button>

                        {dropdownOpen && (
                            <>
                                {/* click-away layer */}
                                <button
                                    aria-label="Close menu"
                                    tabIndex={-1}
                                    className="fixed inset-0 z-40 cursor-default"
                                    onClick={() => setDropdownOpen(false)}
                                />
                                <div role="menu" className="absolute right-0 mt-2 w-60 bg-white rounded-xl shadow-xl border border-stone-200 p-1.5 text-xs z-50 animate-in fade-in zoom-in-95">
                                    <div className="px-3 py-2.5 border-b border-stone-100">
                                        <p className="font-semibold text-stone-900 text-sm">{user.name}</p>
                                        <p className="text-stone-500 text-xs truncate">{user.email}</p>
                                        <span className="inline-block mt-1.5 px-2 py-0.5 rounded-md bg-brand-50 text-brand-700 text-[11px] font-semibold uppercase tracking-wide">
                                            {isAdmin ? 'Administrator' : 'Librarian'}
                                        </span>
                                    </div>

                                    <div className="pt-1">
                                        <button
                                            role="menuitem"
                                            onClick={() => { setDropdownOpen(false); logout(); }}
                                            className="w-full text-left px-3 py-2.5 rounded-lg text-rose-600 hover:bg-rose-50 font-semibold flex items-center gap-2 transition-colors"
                                        >
                                            <LogOut className="w-4 h-4" />
                                            <span>Sign Out</span>
                                        </button>
                                    </div>
                                </div>
                            </>
                        )}
                    </div>
                )}
            </div>
        </header>
    );
}
