import React, { useState } from 'react';
import Sidebar from '../components/layout/Sidebar';
import Header from '../components/layout/Header';

export default function AdminLayout({ 
    activeTab, 
    setActiveTab, 
    onQuickAddBook, 
    onQuickScanBarcode, 
    overdueCount,
    children 
}) {
    const [collapsed, setCollapsed] = useState(false);
    const [mobileOpen, setMobileOpen] = useState(false);

    return (
        <div className="min-h-screen bg-stone-50 flex font-sans antialiased text-stone-900">
            <a
                href="#main-content"
                className="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-[70] focus:px-4 focus:py-2 focus:rounded-lg focus:bg-brand-700 focus:text-white focus:text-sm focus:font-semibold"
            >
                Skip to content
            </a>

            {/* Desktop sidebar: stays pinned while the page scrolls */}
            <div className="hidden md:flex sticky top-0 h-screen shrink-0">
                <Sidebar
                    activeTab={activeTab}
                    setActiveTab={setActiveTab}
                    collapsed={collapsed}
                    setCollapsed={setCollapsed}
                    overdueCount={overdueCount}
                />
            </div>

            {/* Mobile drawer */}
            {mobileOpen && (
                <div className="fixed inset-0 z-50 flex md:hidden">
                    <div 
                        className="fixed inset-0 bg-stone-950/60 backdrop-blur-xs animate-in fade-in"
                        onClick={() => setMobileOpen(false)}
                    />
                    <div className="relative z-10 w-72 max-w-[85vw] h-full animate-in slide-in-from-left-4 shadow-2xl">
                        <Sidebar
                            activeTab={activeTab}
                            setActiveTab={(tab) => { setActiveTab(tab); setMobileOpen(false); }}
                            collapsed={false}
                            setCollapsed={() => {}}
                            overdueCount={overdueCount}
                        />
                    </div>
                </div>
            )}

            {/* Main */}
            <div className="flex-1 flex flex-col min-w-0">
                <Header
                    activeTab={activeTab}
                    onQuickAddBook={onQuickAddBook}
                    onQuickScanBarcode={onQuickScanBarcode}
                    onToggleMobileSidebar={() => setMobileOpen(true)}
                />

                <main id="main-content" className="flex-1 w-full p-4 sm:p-6 lg:p-8">
                    {children}
                </main>
            </div>
        </div>
    );
}
