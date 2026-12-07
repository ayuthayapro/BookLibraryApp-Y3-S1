import React, { useState } from 'react';
import { Library, Mail, Lock, User, ArrowRight, AlertCircle, ShieldCheck, KeyRound } from 'lucide-react';
import { useAuth } from '../../app/AuthContext';
import { useToast } from '../../app/ToastContext';
import Button from '../../components/common/Button';
import Input from '../../components/common/Input';

export default function LoginPage() {
    const { login, register } = useAuth();
    const { showToast } = useToast();

    const [isRegister, setIsRegister] = useState(false);
    const [name, setName] = useState('');
    const [email, setEmail] = useState('');
    const [password, setPassword] = useState('');
    const [passwordConfirmation, setPasswordConfirmation] = useState('');
    const [loading, setLoading] = useState(false);
    const [error, setError] = useState(null);

    const handleSubmit = async (e) => {
        e.preventDefault();
        setError(null);
        setLoading(true);

        const res = isRegister
            ? await register({ name, email, password, password_confirmation: passwordConfirmation })
            : await login(email, password);

        setLoading(false);

        if (!res.success) {
            setError(res.error || 'Authentication failed. Please verify credentials.');
            return;
        }

        showToast(isRegister ? 'Account registered successfully!' : 'Welcome back to BookLibrary!');
    };

    const handlePresetLogin = async (presetEmail, presetPass) => {
        setError(null);
        setLoading(true);
        const res = await login(presetEmail, presetPass);
        setLoading(false);

        if (!res.success) {
            setError(res.error || 'Could not log in with preset account.');
            return;
        }

        showToast('Logged in successfully!');
    };

    return (
        <div className="animate-in fade-in">
            <h2 className="text-3xl font-semibold text-stone-900 tracking-tight">
                {isRegister ? 'Create your account' : 'Welcome back'}
            </h2>
            <p className="text-sm text-stone-500 mt-2">
                {isRegister
                    ? 'Register to start managing the library.'
                    : 'Sign in to the library administration portal.'}
            </p>

            {/* Quick demo access */}
            {!isRegister && (
                <div className="mt-7 p-4 rounded-2xl bg-brand-50/70 border border-brand-100">
                    <span className="text-xs font-semibold text-brand-800 mb-2.5 flex items-center gap-1.5">
                        <KeyRound className="w-3.5 h-3.5" />
                        <span>Quick demo access</span>
                    </span>
                    <div className="grid grid-cols-2 gap-2.5">
                        <button
                            type="button"
                            disabled={loading}
                            onClick={() => handlePresetLogin('test@example.com', 'password')}
                            className="px-3 py-2.5 bg-white hover:bg-brand-50 border border-brand-200 hover:border-brand-400 rounded-xl text-xs font-semibold text-stone-800 flex items-center justify-center gap-1.5 transition-colors shadow-2xs disabled:opacity-60"
                        >
                            <ShieldCheck className="w-4 h-4 text-brand-600" />
                            <span>Super Admin</span>
                        </button>
                        <button
                            type="button"
                            disabled={loading}
                            onClick={() => handlePresetLogin('librarian@example.com', 'password')}
                            className="px-3 py-2.5 bg-white hover:bg-stone-50 border border-stone-300 hover:border-stone-400 rounded-xl text-xs font-semibold text-stone-700 flex items-center justify-center gap-1.5 transition-colors shadow-2xs disabled:opacity-60"
                        >
                            <User className="w-4 h-4 text-stone-500" />
                            <span>Librarian</span>
                        </button>
                    </div>
                </div>
            )}

            {error && (
                <div role="alert" className="mt-5 p-3.5 bg-rose-50 border border-rose-200 rounded-xl flex items-start gap-2.5 text-sm text-rose-700 font-medium">
                    <AlertCircle className="w-4 h-4 text-rose-500 shrink-0 mt-0.5" />
                    <span>{error}</span>
                </div>
            )}

            <form onSubmit={handleSubmit} className="space-y-4 mt-6">
                {isRegister && (
                    <Input
                        label="Full Name"
                        icon={User}
                        required
                        autoComplete="name"
                        value={name}
                        onChange={(e) => setName(e.target.value)}
                        placeholder="Jane Doe"
                    />
                )}

                <Input
                    label="Email Address"
                    icon={Mail}
                    type="email"
                    required
                    autoComplete="email"
                    value={email}
                    onChange={(e) => setEmail(e.target.value)}
                    placeholder="admin@example.com"
                />

                <Input
                    label="Password"
                    icon={Lock}
                    type="password"
                    required
                    autoComplete={isRegister ? 'new-password' : 'current-password'}
                    value={password}
                    onChange={(e) => setPassword(e.target.value)}
                    placeholder="••••••••"
                />

                {isRegister && (
                    <Input
                        label="Confirm Password"
                        icon={Lock}
                        type="password"
                        required
                        autoComplete="new-password"
                        value={passwordConfirmation}
                        onChange={(e) => setPasswordConfirmation(e.target.value)}
                        placeholder="••••••••"
                    />
                )}

                <Button
                    type="submit"
                    size="lg"
                    loading={loading}
                    className="w-full mt-2"
                >
                    <span className="inline-flex items-center justify-center gap-2 whitespace-nowrap">
                        {isRegister ? 'Register Admin Account' : 'Sign In to Dashboard'}
                        <ArrowRight className="w-4 h-4" />
                    </span>
                </Button>
            </form>

            <div className="mt-7 pt-6 border-t border-stone-200 text-center text-sm text-stone-500">
                {isRegister ? (
                    <span>
                        Already have an account?{' '}
                        <button
                            type="button"
                            onClick={() => { setIsRegister(false); setError(null); }}
                            className="text-brand-700 font-semibold hover:underline underline-offset-2"
                        >
                            Log in
                        </button>
                    </span>
                ) : (
                    <span>
                        Need an account?{' '}
                        <button
                            type="button"
                            onClick={() => { setIsRegister(true); setError(null); }}
                            className="text-brand-700 font-semibold hover:underline underline-offset-2"
                        >
                            Register
                        </button>
                    </span>
                )}
            </div>
        </div>
    );
}
