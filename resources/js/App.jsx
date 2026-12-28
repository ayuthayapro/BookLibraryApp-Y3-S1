import React from 'react';
import { createRealtimeClient } from '@neon/realtime/client';
import { RealtimeProvider } from '@neon/realtime-react';
import { AuthProvider } from './app/AuthContext';
import { ToastProvider } from './app/ToastContext';
import ToastContainer from './components/common/ToastContainer';
import AppRoutes from './routes/AppRoutes';

const realtimeUrl = import.meta.env.VITE_NEON_REALTIME_URL;
const realtimeClient = realtimeUrl ? createRealtimeClient({ url: realtimeUrl }) : null;

export default function App() {
    const content = (
        <AuthProvider>
            <ToastProvider>
                <AppRoutes />
                <ToastContainer />
            </ToastProvider>
        </AuthProvider>
    );

    if (!realtimeClient) {
        return content;
    }

    return <RealtimeProvider client={realtimeClient}>{content}</RealtimeProvider>;
}
