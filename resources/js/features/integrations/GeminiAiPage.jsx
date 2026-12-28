import React, { useState, useEffect, useRef } from 'react';
import { 
    Sparkles, 
    Send, 
    BookOpen, 
    Brain, 
    Lightbulb, 
    Bot, 
    User, 
    ArrowRight,
    RefreshCw,
    MessageSquare,
    Bookmark
} from 'lucide-react';
import Card from '../../components/common/Card';
import Button from '../../components/common/Button';
import Input from '../../components/common/Input';
import Badge from '../../components/common/Badge';
import { integrationsService } from '../../services/integrationsService';
import { booksService } from '../../services/booksService';
import { useToast } from '../../app/ToastContext';
import { toSafeArray } from '../../lib/utils';

export default function GeminiAiPage({ initialBookForSummary = null }) {
    const { showToast } = useToast();
    const chatEndRef = useRef(null);

    const [activeMode, setActiveMode] = useState(initialBookForSummary ? 'summarize' : 'chat');

    // Chat state
    const [messages, setMessages] = useState([
        { 
            role: 'assistant', 
            content: 'Hello! I am your Gemini AI Library Assistant. Ask me anything about books in the collection, reading recommendations, or catalog research.' 
        }
    ]);
    const [chatInput, setChatInput] = useState('');
    const [chatLoading, setChatLoading] = useState(false);

    // Recommendations state
    const [prefInput, setPrefInput] = useState('');
    const [recommendations, setRecommendations] = useState(null);
    const [recLoading, setRecLoading] = useState(false);

    // Summarizer state
    const [booksList, setBooksList] = useState([]);
    const [selectedBookId, setSelectedBookId] = useState(initialBookForSummary ? initialBookForSummary.id : '');
    const [summaryResult, setSummaryResult] = useState(null);
    const [summaryLoading, setSummaryLoading] = useState(false);

    // Load books for summarizer
    useEffect(() => {
        booksService.getBooks({ per_page: 50 }).then((res) => {
            setBooksList(toSafeArray(res));
        }).catch(() => {});
    }, []);

    // Scroll chat to bottom
    useEffect(() => {
        if (activeMode === 'chat') {
            chatEndRef.current?.scrollIntoView({ behavior: 'smooth' });
        }
    }, [messages, activeMode]);

    // Send Chat
    const handleSendChat = async (e) => {
        e.preventDefault();
        const msg = chatInput.trim();
        if (!msg || chatLoading) return;

        const newHistory = [...messages, { role: 'user', content: msg }];
        setMessages(newHistory);
        setChatInput('');
        setChatLoading(true);

        try {
            const res = await integrationsService.geminiChat(msg, messages);
            const aiReply = res.data?.reply || res.reply || res.message || 'I processed your request.';
            setMessages([...newHistory, { role: 'assistant', content: aiReply }]);
        } catch (err) {
            showToast(err.message || 'Gemini AI chat failed', 'error');
            setMessages([...newHistory, { role: 'assistant', content: 'Sorry, I encountered an error communicating with Gemini AI. Please try again.' }]);
        } finally {
            setChatLoading(false);
        }
    };

    // Get Recommendations
    const handleGetRecommendations = async (e) => {
        e.preventDefault();
        if (!prefInput.trim() || recLoading) return;

        try {
            setRecLoading(true);
            const res = await integrationsService.geminiRecommendations(prefInput.trim());
            const recs = res.data?.recommendations || res.recommendations || res.data || res;
            setRecommendations(recs);
        } catch (err) {
            showToast(err.message || 'Failed to generate recommendations', 'error');
        } finally {
            setRecLoading(false);
        }
    };

    // Summarize Book
    const handleSummarizeBook = async () => {
        if (!selectedBookId || summaryLoading) return;

        try {
            setSummaryLoading(true);
            const res = await integrationsService.geminiSummarize(selectedBookId);
            const summary = res.data?.summary || res.summary || res.data || res;
            setSummaryResult(summary);
        } catch (err) {
            showToast(err.message || 'Failed to summarize book', 'error');
        } finally {
            setSummaryLoading(false);
        }
    };

    return (
        <div className="space-y-6 animate-in fade-in duration-200">
            {/* Header */}
            <div>
                <h1 className="text-xl sm:text-2xl font-semibold text-stone-900 tracking-tight flex items-center gap-2">
                    <Sparkles className="w-7 h-7 text-purple-600" />
                    Gemini AI Intelligent Tools
                </h1>
                <p className="text-sm text-stone-500 mt-1">
                    Harness Google Gemini's generative intelligence for patron inquiries, personalized reading suggestions, and automated book summaries.
                </p>
            </div>

            {/* Mode Tabs */}
            <div className="flex border-b border-stone-200 gap-6">
                {[
                    { id: 'chat', label: 'AI Library Assistant', icon: MessageSquare },
                    { id: 'recommend', label: 'Smart Recommendations', icon: Lightbulb },
                    { id: 'summarize', label: 'Book Summarizer', icon: BookOpen },
                ].map((tab) => {
                    const Icon = tab.icon;
                    const isActive = activeMode === tab.id;
                    return (
                        <button
                            key={tab.id}
                            onClick={() => setActiveMode(tab.id)}
                            className={`flex items-center gap-2 pb-3 text-sm font-bold border-b-2 transition-all ${
                                isActive
                                    ? 'border-purple-600 text-purple-600'
                                    : 'border-transparent text-stone-500 hover:text-stone-800'
                            }`}
                        >
                            <Icon className="w-4 h-4" />
                            <span>{tab.label}</span>
                        </button>
                    );
                })}
            </div>

            {/* Mode 1: Chat Assistant */}
            {activeMode === 'chat' && (
                <Card className="flex flex-col h-[600px] overflow-hidden">
                    {/* Chat Messages Log */}
                    <div className="flex-1 overflow-y-auto p-6 space-y-4 bg-stone-50/50">
                        {messages.map((m, idx) => (
                            <div
                                key={idx}
                                className={`flex gap-3 max-w-2xl ${
                                    m.role === 'user' ? 'ml-auto flex-row-reverse' : ''
                                }`}
                            >
                                <div
                                    className={`w-8 h-8 rounded-full flex items-center justify-center shrink-0 font-bold text-xs ${
                                        m.role === 'user'
                                            ? 'bg-brand-600 text-white'
                                            : 'bg-[var(--color-accent-soft)] text-[var(--color-on-accent-soft)]'
                                    }`}
                                >
                                    {m.role === 'user' ? <User className="w-4 h-4" /> : <Bot className="w-4 h-4" />}
                                </div>
                                <div
                                    className={`p-4 rounded-2xl text-sm leading-relaxed ${
                                        m.role === 'user'
                                            ? 'bg-brand-600 text-white rounded-tr-xs shadow-xs'
                                            : 'bg-[var(--color-surface-muted)] text-stone-900 border border-[var(--color-border-subtle)] rounded-tl-xs shadow-xs'
                                    }`}
                                >
                                    <p className="whitespace-pre-wrap">{m.content}</p>
                                </div>
                            </div>
                        ))}
                        {chatLoading && (
                            <div className="flex gap-3 max-w-xl">
                                <div className="w-8 h-8 rounded-full bg-[var(--color-accent-soft)] text-[var(--color-on-accent-soft)] flex items-center justify-center shrink-0">
                                    <Bot className="w-4 h-4" />
                                </div>
                                <div className="p-4 rounded-2xl rounded-tl-xs bg-[var(--color-surface-muted)] border border-[var(--color-border-subtle)] text-stone-600 text-sm flex items-center gap-2">
                                    <span className="flex items-center gap-1" aria-hidden="true">
                                        <span className="w-1.5 h-1.5 rounded-full bg-[var(--color-typing-dot-strong)] animate-bounce" />
                                        <span className="w-1.5 h-1.5 rounded-full bg-[var(--color-typing-dot-medium)] animate-bounce [animation-delay:150ms]" />
                                        <span className="w-1.5 h-1.5 rounded-full bg-[var(--color-typing-dot-light)] animate-bounce [animation-delay:300ms]" />
                                    </span>
                                    <span>Gemini is thinking...</span>
                                </div>
                            </div>
                        )}
                        <div ref={chatEndRef} />
                    </div>

                    {/* Chat Input Bar */}
                    <div className="p-4 bg-white border-t border-stone-200">
                        <form onSubmit={handleSendChat} className="flex gap-2">
                            <input
                                type="text"
                                value={chatInput}
                                onChange={(e) => setChatInput(e.target.value)}
                                placeholder="Ask Gemini AI about books, authors, or reading lists..."
                                className="flex-1 rounded-xl border border-stone-300 px-4 py-2.5 text-sm text-stone-900 focus:outline-hidden focus:ring-2 focus:ring-purple-500"
                            />
                            <Button
                                type="submit"
                                variant="purple"
                                icon={Send}
                                loading={chatLoading}
                                disabled={!chatInput.trim()}
                            >
                                Send
                            </Button>
                        </form>
                    </div>
                </Card>
            )}

            {/* Mode 2: Recommendations Engine */}
            {activeMode === 'recommend' && (
                <div className="space-y-6">
                    <Card className="p-6">
                        <form onSubmit={handleGetRecommendations} className="space-y-4">
                            <div>
                                <label className="block text-xs font-bold text-stone-700 uppercase tracking-wider mb-1.5">
                                    Describe Reader Preferences or Topics
                                </label>
                                <textarea
                                    rows="3"
                                    value={prefInput}
                                    onChange={(e) => setPrefInput(e.target.value)}
                                    placeholder="e.g. I enjoyed Dune and Foundation. I am looking for philosophical sci-fi with intricate world-building and political intrigue..."
                                    className="w-full rounded-xl border border-stone-300 p-3 text-sm text-stone-900 focus:outline-hidden focus:ring-2 focus:ring-purple-500"
                                />
                            </div>

                            <div className="flex justify-between items-center">
                                <div className="flex gap-2 text-xs">
                                    {['Mystery Thrillers', 'Clean Architecture', 'History of Rome'].map((sample) => (
                                        <button
                                            key={sample}
                                            type="button"
                                            onClick={() => setPrefInput(sample)}
                                            className="px-2.5 py-1 rounded-full bg-stone-100 hover:bg-purple-50 hover:text-purple-600 text-stone-700 text-xs font-medium"
                                        >
                                            {sample}
                                        </button>
                                    ))}
                                </div>
                                <Button
                                    type="submit"
                                    variant="purple"
                                    icon={Sparkles}
                                    loading={recLoading}
                                    disabled={!prefInput.trim()}
                                >
                                    Generate Recommendations
                                </Button>
                            </div>
                        </form>
                    </Card>

                    {/* Recommendations Output */}
                    {recommendations && (
                        <Card className="p-6">
                            <h3 className="text-base font-extrabold text-stone-900 mb-4 flex items-center gap-2">
                                <Bookmark className="w-5 h-5 text-purple-600" />
                                Recommended Titles from Gemini AI
                            </h3>
                            {Array.isArray(recommendations) ? (
                                <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                                    {recommendations.map((rec, idx) => (
                                        <div key={idx} className="p-4 rounded-xl bg-purple-50/50 border border-purple-100 space-y-1">
                                            <span className="text-[11px] uppercase font-bold text-purple-600 tracking-wider">
                                                {rec.genre || 'Recommended'}
                                            </span>
                                            <h4 className="font-extrabold text-stone-900 text-sm">{rec.title}</h4>
                                            <p className="text-xs text-stone-600">by {rec.author}</p>
                                            <p className="text-xs text-stone-500 mt-2 italic">"{rec.reason}"</p>
                                        </div>
                                    ))}
                                </div>
                            ) : (
                                <div className="prose prose-sm max-w-none text-stone-800 whitespace-pre-wrap leading-relaxed">
                                    {typeof recommendations === 'string'
                                        ? recommendations
                                        : JSON.stringify(recommendations, null, 2)}
                                </div>
                            )}
                        </Card>
                    )}
                </div>
            )}

            {/* Mode 3: Book Summarizer */}
            {activeMode === 'summarize' && (
                <div className="space-y-6">
                    <Card className="p-6">
                        <div className="space-y-4">
                            <div>
                                <label className="block text-xs font-bold text-stone-700 uppercase tracking-wider mb-1.5">
                                    Select Book from Catalog to Summarize
                                </label>
                                <div className="flex gap-3">
                                    <select
                                        value={selectedBookId}
                                        onChange={(e) => setSelectedBookId(e.target.value)}
                                        className="flex-1 rounded-xl border border-stone-300 bg-white px-3 py-2 text-sm text-stone-900 focus:outline-hidden focus:ring-2 focus:ring-purple-500"
                                    >
                                        <option value="">-- Choose Book from Library --</option>
                                        {(Array.isArray(booksList) ? booksList : []).map((b) => (
                                            <option key={b.id} value={b.id}>
                                                {b.title} (by {b.authors || 'Unknown'})
                                            </option>
                                        ))}
                                    </select>
                                    <Button
                                        variant="purple"
                                        icon={Sparkles}
                                        loading={summaryLoading}
                                        disabled={!selectedBookId}
                                        onClick={handleSummarizeBook}
                                    >
                                        Generate Synopsis
                                    </Button>
                                </div>
                            </div>
                        </div>
                    </Card>

                    {summaryResult && (
                        <Card className="p-6">
                            <h3 className="text-base font-extrabold text-stone-900 mb-3 flex items-center gap-2">
                                <BookOpen className="w-5 h-5 text-purple-600" />
                                Executive Synopsis & Takeaways
                            </h3>
                            {typeof summaryResult === 'object' && summaryResult.synopsis ? (
                                <div className="space-y-4">
                                    <div className="p-4 rounded-xl bg-purple-50/50 border border-purple-100">
                                        <span className="text-xs font-bold text-purple-700 uppercase tracking-wider block mb-1">Synopsis</span>
                                        <p className="text-sm text-stone-800 leading-relaxed">{summaryResult.synopsis}</p>
                                    </div>
                                    {summaryResult.key_themes && (
                                        <div>
                                            <span className="text-xs font-bold text-stone-500 uppercase tracking-wider block mb-2">Key Themes</span>
                                            <div className="flex gap-2 flex-wrap">
                                                {(Array.isArray(summaryResult.key_themes) ? summaryResult.key_themes : []).map((t, i) => (
                                                    <Badge key={i} variant="accent" size="xs">{t}</Badge>
                                                ))}
                                            </div>
                                        </div>
                                    )}
                                </div>
                            ) : (
                                <div className="prose prose-sm max-w-none text-stone-800 whitespace-pre-wrap leading-relaxed bg-stone-50 p-4 rounded-xl border border-stone-200">
                                    {typeof summaryResult === 'string'
                                        ? summaryResult
                                        : JSON.stringify(summaryResult, null, 2)}
                                </div>
                            )}
                        </Card>
                    )}
                </div>
            )}
        </div>
    );
}
