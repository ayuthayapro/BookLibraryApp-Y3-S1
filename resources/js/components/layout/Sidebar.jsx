import React from 'react';
import { 
    LayoutDashboard, 
    BookOpen, 
    FolderTree, 
    Layers, 
    Barcode, 
    ArrowLeftRight, 
    AlertTriangle, 
    Users, 
    ShieldCheck, 
    Globe, 
    Sparkles, 
    FileText, 
    ChevronLeft, 
    ChevronRight,
    Library
} from 'lucide-react';
import { useAuth } from '../../app/AuthContext';

export default function Sidebar({ activeTab, setActiveTab, collapsed, setCollapsed, overdueCount = 0 }) {
    const { user, isAdmin } = useAuth();

    const navSections = [
        {
            title: 'Overview',
            items: [
                { id: 'dashboard', label: 'Dashboard', icon: LayoutDashboard },
            ],
        },
        {
            title: 'Catalog',
            items: [
                { id: 'books', label: 'Books Catalog', icon: BookOpen },
                { id: 'categories', label: 'Categories', icon: FolderTree },
            ],
        },
        {
            title: 'Inventory',
            items: [
                { id: 'inventory', label: 'Physical Copies & Stock', icon: Layers },
                { id: 'barcodes', label: 'Barcode Scanner & Labels', icon: Barcode },
            ],
        },
        {
            title: 'Circulation',
            items: [
                { id: 'borrowing', label: 'Borrowing & Returns', icon: ArrowLeftRight },
                { 
                    id: 'overdue', 
                    label: 'Overdue Books', 
                    icon: AlertTriangle, 
                    badge: overdueCount > 0 ? overdueCount : null,
                    badgeColor: 'bg-rose-500' 
                },
            ],
        },
        {
            title: 'Administration',
            items: [
                { id: 'members', label: 'User & Member Accounts', icon: Users, adminOnly: true },
                { id: 'administrators', label: 'Roles & Access', icon: ShieldCheck, adminOnly: true, superBadge: 'Super' },
            ],
        },
        {
            title: 'Reports & Tools',
            items: [
                { id: 'reports', label: 'Audit & Reports', icon: FileText },
                { id: 'google', label: 'Google Books Import', icon: Globe },
                { id: 'ai', label: 'Gemini AI Tools', icon: Sparkles, badge: 'AI', badgeColor: 'bg-[var(--color-accent-soft)]', badgeTextColor: 'text-[var(--color-on-accent-soft)]' },
            ],
        },
    ];

    return (
        <aside 
            className={`bg-brand-950 text-stone-300 flex flex-col shrink-0 h-full transition-[width] duration-300 z-30 select-none ${
                collapsed ? 'w-20' : 'w-64'
            }`}
        >
            {/* Brand */}
            <div className={`h-16 flex items-center border-b border-white/10 ${collapsed ? 'justify-center px-2' : 'justify-between px-4'}`}>
                <button
                    onClick={() => setActiveTab('dashboard')} 
                    aria-label="Go to dashboard"
                    className={`flex items-center gap-3 overflow-hidden text-left ${collapsed ? 'hidden' : ''}`}
                >
                    <div className="w-9 h-9 rounded-lg bg-brand-600 ring-1 ring-white/15 flex items-center justify-center text-white shrink-0">
                        <Library className="w-5 h-5" />
                    </div>
                    <div className="truncate">
                        <span className="font-display font-semibold text-white text-lg tracking-tight block leading-tight">
                            BookLibrary
                        </span>
                        <span className="text-[11px] font-semibold text-brass-400 uppercase tracking-[0.14em]">
                            Admin Portal
                        </span>
                    </div>
                </button>

                <button
                    onClick={() => setCollapsed(!collapsed)}
                    title={collapsed ? 'Expand sidebar' : 'Collapse sidebar'}
                    aria-label={collapsed ? 'Expand sidebar' : 'Collapse sidebar'}
                    className="text-stone-400 hover:text-white p-1.5 rounded-lg hover:bg-white/10 transition-colors hidden md:block"
                >
                    {collapsed ? <ChevronRight className="w-4 h-4" /> : <ChevronLeft className="w-4 h-4" />}
                </button>
            </div>

            {/* Navigation */}
            <nav aria-label="Main" className="flex-1 overflow-y-auto px-3 py-5 space-y-6 no-scrollbar">
                {navSections.map((section, sIdx) => {
                    const visibleItems = section.items.filter(item => !item.adminOnly || isAdmin);
                    if (visibleItems.length === 0) return null;

                    return (
                        <div key={sIdx} className="space-y-0.5">
                            {!collapsed ? (
                                <p className="px-3 text-[11px] font-semibold tracking-[0.12em] text-brand-200/70 uppercase mb-1.5">
                                    {section.title}
                                </p>
                            ) : (
                                sIdx > 0 && <div className="mx-3 mb-3 border-t border-white/10" />
                            )}

                            {visibleItems.map((item) => {
                                const Icon = item.icon;
                                const isActive = activeTab === item.id;

                                return (
                                    <button
                                        key={item.id}
                                        onClick={() => setActiveTab(item.id)}
                                        title={collapsed ? item.label : undefined}
                                        aria-label={collapsed ? item.label : undefined}
                                        aria-current={isActive ? 'page' : undefined}
                                        className={`group w-full flex items-center gap-3 py-2.5 rounded-lg text-[13px] font-medium transition-colors relative ${
                                            collapsed ? 'justify-center px-0' : 'px-3'
                                        } ${
                                            isActive
                                                ? 'bg-white/10 text-white'
                                                : 'text-stone-400 hover:text-white hover:bg-white/5'
                                        }`}
                                    >
                                        {isActive && (
                                            <span className="absolute left-0 top-1/2 -translate-y-1/2 h-5 w-[3px] rounded-r-full bg-brass-400" />
                                        )}
                                        <Icon className={`w-[18px] h-[18px] shrink-0 ${isActive ? 'text-brass-400' : 'text-stone-400 group-hover:text-stone-300'}`} />
                                        
                                        {!collapsed && (
                                            <>
                                                <span className="truncate flex-1 text-left">{item.label}</span>
                                                {item.badge && (
                                                    <span className={`text-[11px] min-w-5 text-center px-1.5 py-0.5 rounded-full font-bold shrink-0 ${item.badgeColor || 'bg-stone-700'} ${item.badgeTextColor || 'text-white'}`}>
                                                        {item.badge}
                                                    </span>
                                                )}
                                                {item.superBadge && (
                                                    <span className="text-[10px] px-1.5 py-0.5 rounded-md bg-brass-400/15 text-brass-400 border border-brass-400/30 font-semibold uppercase tracking-wide">
                                                        {item.superBadge}
                                                    </span>
                                                )}
                                            </>
                                        )}
                                        {collapsed && item.badge && (
                                            <span className={`absolute top-1.5 right-4 w-2 h-2 rounded-full ring-2 ring-brand-950 ${item.badgeColor || 'bg-stone-500'}`} />
                                        )}
                                    </button>
                                );
                            })}
                        </div>
                    );
                })}
            </nav>

            {/* Signed-in user */}
            {user && (
                <div className="p-3 border-t border-white/10">
                    <div className={`flex items-center gap-3 ${collapsed ? 'justify-center' : 'px-1'}`}>
                        <div className="w-9 h-9 rounded-full bg-brass-400 text-brand-950 font-bold text-sm flex items-center justify-center shrink-0">
                            {user.name?.charAt(0).toUpperCase()}
                        </div>
                        {!collapsed && (
                            <div className="truncate flex-1">
                                <span className="text-[13px] font-semibold text-white block truncate leading-tight">
                                    {user.name}
                                </span>
                                <span className="text-[11px] text-stone-400 font-medium block truncate">
                                    {user.roles?.[0]?.display_name || user.roles?.[0]?.name || (isAdmin ? 'Admin' : 'Staff')}
                                </span>
                            </div>
                        )}
                    </div>
                </div>
            )}
        </aside>
    );
}
