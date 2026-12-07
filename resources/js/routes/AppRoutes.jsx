import React, { useState, useEffect } from 'react';
import { useAuth } from '../app/AuthContext';
import AuthLayout from '../layouts/AuthLayout';
import AdminLayout from '../layouts/AdminLayout';
import LoginPage from '../features/auth/LoginPage';
import DashboardPage from '../features/dashboard/DashboardPage';
import BooksPage from '../features/books/BooksPage';
import CategoriesPage from '../features/categories/CategoriesPage';
import InventoryPage from '../features/inventory/InventoryPage';
import BarcodesPage from '../features/inventory/BarcodesPage';
import BorrowingPage from '../features/borrowing/BorrowingPage';
import MembersPage from '../features/members/MembersPage';
import AdministratorsPage from '../features/administrators/AdministratorsPage';
import ReportsPage from '../features/reports/ReportsPage';
import GoogleBooksPage from '../features/integrations/GoogleBooksPage';
import GeminiAiPage from '../features/integrations/GeminiAiPage';
import ErrorBoundary from '../components/common/ErrorBoundary';
import { loansService } from '../services/loansService';

export default function AppRoutes() {
    const { user, loading } = useAuth();
    const [activeTab, setActiveTab] = useState('dashboard');
    const [overdueCount, setOverdueCount] = useState(0);

    // Cross-page payload state
    const [scannedCopyForLoan, setScannedCopyForLoan] = useState(null);
    const [bookForSummary, setBookForSummary] = useState(null);
    const [inventorySearch, setInventorySearch] = useState('');
    const [quickAddBookTrigger, setQuickAddBookTrigger] = useState(false);

    // Fetch overdue count for badge indicator
    useEffect(() => {
        if (user) {
            loansService.getOverdueLoans({ per_page: 1 }).then((res) => {
                setOverdueCount(res.total || 0);
            }).catch(() => {});
        }
    }, [user, activeTab]);

    // Loading screen while checking initial session token
    if (loading) {
        return (
            <div role="status" className="min-h-screen bg-brand-950 flex flex-col items-center justify-center text-white">
                <div className="w-14 h-14 rounded-xl bg-brand-600 ring-1 ring-white/15 flex items-center justify-center animate-pulse mb-5">
                    <span className="font-display text-2xl font-semibold">B</span>
                </div>
                <div className="flex items-center gap-2 text-stone-300 text-sm font-medium">
                    <span className="w-2 h-2 rounded-full bg-brass-400 animate-ping"></span>
                    <span>Opening the library…</span>
                </div>
            </div>
        );
    }

    // Unauthenticated: render Login Page inside AuthLayout
    if (!user) {
        return (
            <AuthLayout>
                <LoginPage />
            </AuthLayout>
        );
    }

    // Navigation callbacks
    const handleQuickAddBook = () => {
        setActiveTab('books');
        setQuickAddBookTrigger(true);
    };

    const handleQuickScanBarcode = () => {
        setActiveTab('barcodes');
    };

    const handleNavigateToLoanWithCopy = (copy) => {
        setScannedCopyForLoan(copy);
        setActiveTab('borrowing');
    };

    const handleSummarizeBook = (book) => {
        setBookForSummary(book);
        setActiveTab('ai');
    };

    const handleManageCopies = (book) => {
        setInventorySearch(book?.title || '');
        setActiveTab('inventory');
    };

    // Render active tab view
    const renderActiveContent = () => {
        switch (activeTab) {
            case 'dashboard':
                return (
                    <DashboardPage
                        onNavigateTab={(tab) => setActiveTab(tab)}
                        onQuickAddBook={handleQuickAddBook}
                    />
                );

            case 'books':
                return (
                    <BooksPage
                        initialAddOpen={quickAddBookTrigger}
                        onAddModalClosed={() => setQuickAddBookTrigger(false)}
                        onManageCopies={handleManageCopies}
                        onAiSummarize={handleSummarizeBook}
                    />
                );

            case 'categories':
                return <CategoriesPage />;

            case 'inventory':
                return (
                    <InventoryPage
                        initialSearch={inventorySearch}
                        onClearInitialSearch={() => setInventorySearch('')}
                        onNavigateToScanner={() => setActiveTab('barcodes')}
                    />
                );

            case 'barcodes':
                return (
                    <BarcodesPage
                        onNavigateToLoan={handleNavigateToLoanWithCopy}
                    />
                );

            case 'borrowing':
                return (
                    <BorrowingPage
                        isOverdueOnly={false}
                        initialCopy={scannedCopyForLoan}
                    />
                );

            case 'overdue':
                return (
                    <BorrowingPage
                        isOverdueOnly={true}
                    />
                );

            case 'members':
                return <MembersPage />;

            case 'administrators':
                return <AdministratorsPage />;

            case 'reports':
                return <ReportsPage />;

            case 'google':
                return (
                    <GoogleBooksPage
                        onImportSuccess={() => setActiveTab('books')}
                    />
                );

            case 'ai':
                return (
                    <GeminiAiPage
                        initialBookForSummary={bookForSummary}
                    />
                );

            default:
                return (
                    <DashboardPage
                        onNavigateTab={(tab) => setActiveTab(tab)}
                        onQuickAddBook={handleQuickAddBook}
                    />
                );
        }
    };

    return (
        <AdminLayout
            activeTab={activeTab}
            setActiveTab={setActiveTab}
            onQuickAddBook={handleQuickAddBook}
            onQuickScanBarcode={handleQuickScanBarcode}
            overdueCount={overdueCount}
        >
            <ErrorBoundary key={activeTab}>
                {renderActiveContent()}
            </ErrorBoundary>
        </AdminLayout>
    );
}

