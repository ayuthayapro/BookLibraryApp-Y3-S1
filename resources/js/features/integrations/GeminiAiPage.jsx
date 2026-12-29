import React, { useState, useEffect, useRef } from 'react';
import {
    Sparkles,
    Send,
    BookOpen,
    Lightbulb,
    Bot,
    User,
    MessageSquare,
    Bookmark,
    Star,
} from 'lucide-react';
import Card from '../../components/common/Card';
import Button from '../../components/common/Button';
import Badge from '../../components/common/Badge';
import { integrationsService } from '../../services/integrationsService';
import { booksService } from '../../services/booksService';
import { useToast } from '../../app/ToastContext';
import { toSafeArray } from '../../lib/utils';

function renderInlineMarkdown(text) {
    if (!text) return null;
    const parts = String(text).split(/(\*\*[^*]+\*\*|\*[^*]+\*)/g);
    return parts.map((part, idx) => {
        if (part.startsWith('**') && part.endsWith('**')) {
            return (
                <strong key={idx} className="font-semibold text-stone-900">
                    {part.slice(2, -2)}
                </strong>
            );
        }
        if (part.startsWith('*') && part.endsWith('*')) {
            return (
                <em key={idx} className="italic text-stone-700">
                    {part.slice(1, -1)}
                </em>
            );
        }
        return <React.Fragment key={idx}>{part}</React.Fragment>;
    });
}

function ChatMarkdown({ content }) {
    const lines = String(content || '').split('\n');
    const blocks = [];
    let i = 0;

    while (i < lines.length) {
        const line = lines[i].trimEnd();

        if (!line.trim()) {
            i++;
            continue;
        }

        // Markdown table
        if (line.trim().startsWith('|') && i + 1 < lines.length && lines[i + 1].includes('---')) {
            const parseRow = (rowStr) =>
                rowStr
                    .trim()
                    .replace(/^\|/, '')
                    .replace(/\|$/, '')
                    .split('|')
                    .map((cell) => cell.trim());

            const headers = parseRow(line);
            i += 2; // Skip header + separator
            const rows = [];
            while (i < lines.length && lines[i].trim().startsWith('|')) {
                rows.push(parseRow(lines[i]));
                i++;
            }
            blocks.push(
                <div key={`tbl-${i}`} className="overflow-x-auto my-2 rounded-xl border border-[var(--color-border-subtle)] bg-white">
                    <table className="w-full text-xs text-left border-collapse">
                        <thead className="bg-stone-100/80 text-stone-700">
                            <tr>
                                {headers.map((h, hi) => (
                                    <th key={hi} className="px-3 py-2 font-semibold border-b border-[var(--color-border-subtle)]">
                                        {renderInlineMarkdown(h)}
                                    </th>
                                ))}
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-[var(--color-border-faint)]">
                            {rows.map((r, ri) => (
                                <tr key={ri}>
                                    {r.map((cell, ci) => (
                                        <td key={ci} className="px-3 py-2 text-stone-700">
                                            {renderInlineMarkdown(cell)}
                                        </td>
                                    ))}
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            );
            continue;
        }

        // Heading
        if (line.startsWith('### ')) {
            blocks.push(
                <h4 key={`h-${i}`} className="text-sm font-bold text-stone-900 mt-1 first:mt-0">
                    {renderInlineMarkdown(line.slice(4))}
                </h4>
            );
            i++;
            continue;
        }
        if (line.startsWith('## ')) {
            blocks.push(
                <h3 key={`h2-${i}`} className="text-sm font-extrabold text-stone-900 mt-1 first:mt-0">
                    {renderInlineMarkdown(line.slice(3))}
                </h3>
            );
            i++;
            continue;
        }

        // Blockquote
        if (line.trim().startsWith('> ')) {
            const quoteLines = [];
            while (i < lines.length && lines[i].trim().startsWith('> ')) {
                quoteLines.push(lines[i].trim().slice(2));
                i++;
            }
            blocks.push(
                <blockquote
                    key={`bq-${i}`}
                    className="border-l-2 border-brand-500 bg-white/70 pl-3 pr-2 py-1.5 rounded-r-lg text-xs text-stone-700 my-1.5"
                >
                    {quoteLines.map((ql, qli) => (
                        <p key={qli}>{renderInlineMarkdown(ql)}</p>
                    ))}
                </blockquote>
            );
            continue;
        }

        // Bullet list
        if (/^\s*[-*]\s+/.test(line)) {
            const items = [];
            while (i < lines.length && /^\s*[-*]\s+/.test(lines[i])) {
                items.push(lines[i].replace(/^\s*[-*]\s+/, ''));
                i++;
            }
            blocks.push(
                <ul key={`ul-${i}`} className="list-disc pl-5 space-y-1 text-sm text-stone-800">
                    {items.map((item, ii) => (
                        <li key={ii}>{renderInlineMarkdown(item)}</li>
                    ))}
                </ul>
            );
            continue;
        }

        // Numbered list item with optional indented sub-bullets
        if (/^\d+\.\s+/.test(line.trim())) {
            const items = [];
            while (i < lines.length && (/^\d+\.\s+/.test(lines[i].trim()) || /^\s+[-*]\s+/.test(lines[i]))) {
                if (/^\d+\.\s+/.test(lines[i].trim())) {
                    items.push({
                        title: lines[i].trim().replace(/^\d+\.\s+/, ''),
                        details: [],
                    });
                } else if (items.length > 0) {
                    items[items.length - 1].details.push(lines[i].replace(/^\s+[-*]\s+/, ''));
                }
                i++;
            }
            blocks.push(
                <ol key={`ol-${i}`} className="list-decimal pl-5 space-y-2 text-sm text-stone-800">
                    {items.map((item, ii) => (
                        <li key={ii} className="space-y-0.5">
                            <div>{renderInlineMarkdown(item.title)}</div>
                            {item.details.length > 0 && (
                                <ul className="list-disc pl-4 space-y-0.5 text-xs text-stone-600">
                                    {item.details.map((d, di) => (
                                        <li key={di}>{renderInlineMarkdown(d)}</li>
                                    ))}
                                </ul>
                            )}
                        </li>
                    ))}
                </ol>
            );
            continue;
        }

        // Regular paragraph
        blocks.push(
            <p key={`p-${i}`} className="text-sm text-stone-800 leading-relaxed">
                {renderInlineMarkdown(line)}
            </p>
        );
        i++;
    }

    return <div className="space-y-2">{blocks}</div>;
}

function MatchedBookCard({ book, onAskAbout }) {
    const inCatalog = Boolean(book.in_catalog);
    const availableCopies = Number(book.available_copies || 0);
    const title = book.title || 'Untitled';
    const authors = book.authors || book.author || 'Unknown Author';
    const category = book.category || book.genre || 'General';

    return (
        <div className="flex gap-3 p-3 rounded-xl bg-white border border-[var(--color-border-subtle)] shadow-2xs hover:border-brand-300 transition-colors">
            <div className="w-12 h-16 rounded-lg overflow-hidden bg-[var(--color-cover-background)] border border-[var(--color-border-faint)] shrink-0 flex items-center justify-center">
                {book.cover_url ? (
                    <img
                        src={book.cover_url}
                        alt={title}
                        className="w-full h-full object-cover"
                        loading="lazy"
                    />
                ) : (
                    <BookOpen className="w-5 h-5 text-brand-500" />
                )}
            </div>
            <div className="min-w-0 flex-1 space-y-1">
                <div className="flex items-start justify-between gap-2">
                    <h5 className="text-xs font-bold text-stone-900 leading-snug line-clamp-2">
                        {book.learning_order ? `#${book.learning_order} ` : ''}
                        {title}
                    </h5>
                    {book.rating ? (
                        <span className="inline-flex items-center gap-0.5 text-[11px] font-semibold text-amber-700 shrink-0">
                            <Star className="w-3 h-3 fill-amber-400 text-amber-400" />
                            {book.rating}
                        </span>
                    ) : null}
                </div>
                <p className="text-[11px] text-stone-500 truncate">by {authors}</p>
                <div className="flex flex-wrap items-center gap-1.5 pt-0.5">
                    <Badge variant="default" size="xs">{category}</Badge>
                    {book.difficulty_level && (
                        <Badge variant="info" size="xs">{book.difficulty_level}</Badge>
                    )}
                    {inCatalog ? (
                        <Badge variant={availableCopies > 0 ? 'success' : 'warning'} size="xs">
                            {availableCopies > 0 ? `${availableCopies} available` : 'Checked out'}
                        </Badge>
                    ) : (
                        <Badge variant="primary" size="xs">External</Badge>
                    )}
                </div>
                {onAskAbout && (
                    <button
                        type="button"
                        onClick={() => onAskAbout(`Tell me more about "${title}"`)}
                        className="text-[11px] font-semibold text-brand-600 hover:underline pt-0.5"
                    >
                        Ask about this book
                    </button>
                )}
            </div>
        </div>
    );
}

export default function GeminiAiPage({ initialBookForSummary = null }) {
    const { showToast } = useToast();
    const chatEndRef = useRef(null);

    const [activeMode, setActiveMode] = useState(initialBookForSummary ? 'summarize' : 'chat');

    // Chat state
    const [messages, setMessages] = useState([
        {
            role: 'assistant',
            content: 'Hello! I am your AI Library Assistant. Ask me about books in the collection, personalized learning paths, availability, or comparisons.',
            suggestions: [
                'What books are available now?',
                'I want to learn Flutter from zero',
                'Compare Clean Code and Design Patterns',
            ],
            matched_books: [],
        },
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
            if (res.success) {
                setBooksList(toSafeArray(res));
            }
        }).catch(() => {});
    }, []);

    // Scroll chat to bottom
    useEffect(() => {
        if (activeMode === 'chat') {
            chatEndRef.current?.scrollIntoView({ behavior: 'smooth' });
        }
    }, [messages, chatLoading, activeMode]);

    const sendChatMessage = async (rawMessage) => {
        const msg = String(rawMessage || '').trim();
        if (!msg || chatLoading) return;

        // Trim history payload to stay within backend validation (max 4000 chars per turn)
        const historyPayload = messages
            .slice(-14)
            .map((m) => ({
                role: m.role === 'assistant' ? 'assistant' : 'user',
                content: String(m.content || '').slice(0, 3900),
            }))
            .filter((m) => m.content.trim() !== '');

        const newHistory = [...messages, { role: 'user', content: msg }];
        setMessages(newHistory);
        setChatInput('');
        setChatLoading(true);

        try {
            const res = await integrationsService.geminiChat(msg, historyPayload);
            if (!res.success) {
                const errMsg = res.error || 'AI Assistant chat failed.';
                showToast(errMsg, 'error');
                setMessages([
                    ...newHistory,
                    {
                        role: 'assistant',
                        content: `Sorry, I couldn't process that request: ${errMsg}`,
                        suggestions: [],
                        matched_books: [],
                    },
                ]);
                return;
            }

            const payload = res.data || {};
            const aiReply = payload.reply || payload.message || 'I processed your request.';
            setMessages([
                ...newHistory,
                {
                    role: 'assistant',
                    content: aiReply,
                    suggestions: Array.isArray(payload.suggestions) ? payload.suggestions : [],
                    matched_books: Array.isArray(payload.matched_books) ? payload.matched_books : [],
                },
            ]);
        } catch (err) {
            showToast(err.message || 'AI Assistant chat failed', 'error');
            setMessages([
                ...newHistory,
                {
                    role: 'assistant',
                    content: 'Sorry, I encountered an error communicating with the AI Assistant. Please try again.',
                    suggestions: [],
                    matched_books: [],
                },
            ]);
        } finally {
            setChatLoading(false);
        }
    };

    // Send Chat Form Submit
    const handleSendChat = async (e) => {
        e.preventDefault();
        await sendChatMessage(chatInput);
    };

    // Get Recommendations
    const handleGetRecommendations = async (e) => {
        e.preventDefault();
        if (!prefInput.trim() || recLoading) return;

        try {
            setRecLoading(true);
            const res = await integrationsService.geminiRecommendations(prefInput.trim());
            if (!res.success) {
                showToast(res.error || 'Failed to generate recommendations', 'error');
                return;
            }
            const recs = res.data?.recommendations ?? res.data;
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
            if (!res.success) {
                showToast(res.error || 'Failed to summarize book', 'error');
                return;
            }
            const summary = res.data?.summary || res.data;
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
                    Harness generative intelligence for patron inquiries, personalized reading suggestions, and automated book summaries.
                </p>
            </div>

            {/* Mode Tabs */}
            <div className="flex border-b border-stone-200 gap-6 overflow-x-auto">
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
                            className={`flex items-center gap-2 pb-3 text-sm font-bold border-b-2 transition-all whitespace-nowrap ${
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
                <Card className="flex flex-col h-[640px] overflow-hidden">
                    {/* Chat Messages Log */}
                    <div className="flex-1 overflow-y-auto p-6 space-y-5 bg-stone-50/50">
                        {messages.map((m, idx) => {
                            const isLastMessage = idx === messages.length - 1;
                            return (
                                <div
                                    key={idx}
                                    className={`flex gap-3 ${
                                        m.role === 'user' ? 'ml-auto flex-row-reverse max-w-2xl' : 'max-w-3xl'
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
                                    <div className={`space-y-2.5 min-w-0 flex-1 ${m.role === 'user' ? 'flex flex-col items-end' : ''}`}>
                                        <div
                                            className={`p-4 rounded-2xl text-sm leading-relaxed ${
                                                m.role === 'user'
                                                    ? 'bg-brand-600 text-white rounded-tr-xs shadow-xs'
                                                    : 'bg-[var(--color-surface-muted)] text-stone-900 border border-[var(--color-border-subtle)] rounded-tl-xs shadow-xs w-full'
                                            }`}
                                        >
                                            {m.role === 'user' ? (
                                                <p className="whitespace-pre-wrap">{m.content}</p>
                                            ) : (
                                                <ChatMarkdown content={m.content} />
                                            )}
                                        </div>

                                        {m.role === 'assistant' && Array.isArray(m.matched_books) && m.matched_books.length > 0 && (
                                            <div className="grid grid-cols-1 sm:grid-cols-2 gap-2.5 w-full">
                                                {m.matched_books.slice(0, 6).map((book, bIdx) => (
                                                    <MatchedBookCard
                                                        key={book.google_book_id || book.id || bIdx}
                                                        book={book}
                                                        onAskAbout={sendChatMessage}
                                                    />
                                                ))}
                                            </div>
                                        )}

                                        {m.role === 'assistant' && isLastMessage && !chatLoading && Array.isArray(m.suggestions) && m.suggestions.length > 0 && (
                                            <div className="flex flex-wrap gap-1.5 pt-0.5">
                                                {m.suggestions.map((suggestion, sIdx) => (
                                                    <button
                                                        key={sIdx}
                                                        type="button"
                                                        onClick={() => sendChatMessage(suggestion)}
                                                        className="px-3 py-1 rounded-full bg-white border border-stone-200 hover:border-brand-300 hover:bg-brand-50 text-xs font-medium text-stone-700 hover:text-brand-700 transition-colors"
                                                    >
                                                        {suggestion}
                                                    </button>
                                                ))}
                                            </div>
                                        )}
                                    </div>
                                </div>
                            );
                        })}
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
                                    <span>Assistant is thinking...</span>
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
                                maxLength={1000}
                                placeholder="Ask about books, authors, learning paths, or availability..."
                                className="flex-1 rounded-xl border border-stone-300 px-4 py-2.5 text-sm text-stone-900 focus:outline-hidden focus:ring-2 focus:ring-purple-500"
                            />
                            <Button
                                type="submit"
                                variant="primary"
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
                                    maxLength={500}
                                    placeholder="e.g. I enjoyed Dune and Foundation. I am looking for philosophical sci-fi with intricate world-building and political intrigue..."
                                    className="w-full rounded-xl border border-stone-300 p-3 text-sm text-stone-900 focus:outline-hidden focus:ring-2 focus:ring-purple-500"
                                />
                            </div>

                            <div className="flex flex-wrap justify-between items-center gap-3">
                                <div className="flex gap-2 flex-wrap text-xs">
                                    {['Flutter from zero', 'Clean Architecture', 'Business and Psychology'].map((sample) => (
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
                                    variant="primary"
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
                                Recommended Titles
                            </h3>
                            {Array.isArray(recommendations) ? (
                                <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                                    {recommendations.map((rec, idx) => (
                                        <div key={rec.google_book_id || rec.book_id || idx} className="p-4 rounded-xl bg-purple-50/50 border border-purple-100 flex gap-3.5">
                                            <div className="w-14 h-20 rounded-lg overflow-hidden bg-white border border-purple-100 shrink-0 flex items-center justify-center">
                                                {rec.cover_url ? (
                                                    <img src={rec.cover_url} alt={rec.title} className="w-full h-full object-cover" loading="lazy" />
                                                ) : (
                                                    <BookOpen className="w-5 h-5 text-purple-600" />
                                                )}
                                            </div>
                                            <div className="min-w-0 flex-1 space-y-1">
                                                <div className="flex items-start justify-between gap-2">
                                                    <span className="text-[11px] uppercase font-bold text-purple-600 tracking-wider truncate">
                                                        {rec.learning_order ? `#${rec.learning_order} · ` : ''}
                                                        {rec.genre || 'Recommended'}
                                                    </span>
                                                    {rec.rating ? (
                                                        <span className="inline-flex items-center gap-0.5 text-[11px] font-semibold text-amber-700 shrink-0">
                                                            <Star className="w-3 h-3 fill-amber-400 text-amber-400" />
                                                            {rec.rating}
                                                        </span>
                                                    ) : null}
                                                </div>
                                                <h4 className="font-extrabold text-stone-900 text-sm leading-snug">{rec.title}</h4>
                                                <p className="text-xs text-stone-600">by {rec.author}</p>
                                                <div className="flex flex-wrap gap-1.5 pt-0.5">
                                                    {rec.difficulty_level && (
                                                        <Badge variant="info" size="xs">{rec.difficulty_level}</Badge>
                                                    )}
                                                    {rec.in_catalog ? (
                                                        <Badge variant={rec.available_copies > 0 ? 'success' : 'warning'} size="xs">
                                                            {rec.available_copies > 0 ? `${rec.available_copies} available` : 'Checked out'}
                                                        </Badge>
                                                    ) : (
                                                        <Badge variant="default" size="xs">External API</Badge>
                                                    )}
                                                </div>
                                                {rec.reason && (
                                                    <p className="text-xs text-stone-600 mt-1.5 italic">
                                                        {renderInlineMarkdown(rec.reason)}
                                                    </p>
                                                )}
                                            </div>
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
                                <div className="flex flex-col sm:flex-row gap-3">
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
                                        variant="primary"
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
                            <div className="flex flex-wrap items-center justify-between gap-2 mb-3">
                                <h3 className="text-base font-extrabold text-stone-900 flex items-center gap-2">
                                    <BookOpen className="w-5 h-5 text-purple-600" />
                                    Executive Synopsis & Takeaways
                                </h3>
                                {typeof summaryResult === 'object' && summaryResult.difficulty_level && (
                                    <Badge variant="info" size="xs">{summaryResult.difficulty_level}</Badge>
                                )}
                            </div>
                            {typeof summaryResult === 'object' && summaryResult.synopsis ? (
                                <div className="space-y-4">
                                    <div className="p-4 rounded-xl bg-purple-50/50 border border-purple-100">
                                        <span className="text-xs font-bold text-purple-700 uppercase tracking-wider block mb-1">Synopsis</span>
                                        <p className="text-sm text-stone-800 leading-relaxed">{summaryResult.synopsis}</p>
                                    </div>
                                    {summaryResult.target_audience && (
                                        <div>
                                            <span className="text-xs font-bold text-stone-500 uppercase tracking-wider block mb-1">Target Audience</span>
                                            <p className="text-sm text-stone-700">{summaryResult.target_audience}</p>
                                        </div>
                                    )}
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
