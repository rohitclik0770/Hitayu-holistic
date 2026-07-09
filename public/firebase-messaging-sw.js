importScripts('https://www.gstatic.com/firebasejs/10.13.2/firebase-app-compat.js');
importScripts('https://www.gstatic.com/firebasejs/10.13.2/firebase-messaging-compat.js');

// This config is client-safe (Firebase web config is not a secret) and must be
// hardcoded here — service workers cannot receive server-rendered values.
firebase.initializeApp({
    apiKey: 'AIzaSyAYzkPW6x-kZqUiAs4WBPfllMTV16vNwBY',
    authDomain: 'hitayu-holistic.firebaseapp.com',
    projectId: 'hitayu-holistic',
    storageBucket: 'hitayu-holistic.firebasestorage.app',
    messagingSenderId: '635689599056',
    appId: '1:635689599056:web:c7a4c5a8262614b5841155',
});

const messaging = firebase.messaging();

messaging.onBackgroundMessage(function (payload) {
    const title = (payload.notification && payload.notification.title) || 'Hitayu CRM';
    const options = {
        body: (payload.notification && payload.notification.body) || '',
        icon: '/favicon/apple-touch-icon.png',
        data: payload.data || {},
    };

    self.registration.showNotification(title, options);
});

self.addEventListener('notificationclick', function (event) {
    event.notification.close();
    const url = (event.notification.data && event.notification.data.url) || '/';
    event.waitUntil(clients.openWindow(url));
});
