@if (filled(config('webpush.vapid.public_key')))
    <div
        x-data="pushNotifications({
            publicKey: @js(config('webpush.vapid.public_key')),
            url: @js(route('push.store')),
            testUrl: @js(route('push.test')),
            csrf: @js(csrf_token()),
        })"
        x-show="supported"
        x-cloak
        class="flex items-center"
    >
        <x-filament::icon-button
            icon="heroicon-o-bell"
            label="Ativar notificações de contas vencidas"
            x-show="!subscribed"
            x-on:click="subscribe()"
            x-bind:disabled="busy"
        />
        <x-filament::icon-button
            icon="heroicon-s-bell-alert"
            color="primary"
            label="Desativar notificações de contas vencidas"
            x-show="subscribed"
            x-on:click="unsubscribe()"
            x-bind:disabled="busy"
        />
        <x-filament::icon-button
            icon="heroicon-o-paper-airplane"
            label="Enviar notificação de teste"
            x-show="subscribed"
            x-on:click="test()"
            x-bind:disabled="busy"
        />
    </div>

    <script>
        document.addEventListener('alpine:init', () => {
            Alpine.data('pushNotifications', (config) => ({
                supported: false,
                subscribed: false,
                busy: false,

                async init() {
                    this.supported = 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;

                    if (!this.supported) {
                        return;
                    }

                    const registration = await navigator.serviceWorker.ready;
                    const subscription = await registration.pushManager.getSubscription();

                    this.subscribed = !!subscription && Notification.permission === 'granted';
                },

                notify(title, body, type = 'success') {
                    if (window.FilamentNotification) {
                        new window.FilamentNotification().title(title).body(body)[type]().send();
                    } else {
                        alert(title + (body ? '\n' + body : ''));
                    }
                },

                headers() {
                    return {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': config.csrf,
                    };
                },

                urlBase64ToUint8Array(base64) {
                    const padded = (base64 + '='.repeat((4 - (base64.length % 4)) % 4)).replace(/-/g, '+').replace(/_/g, '/');
                    const raw = atob(padded);

                    return Uint8Array.from([...raw].map((char) => char.charCodeAt(0)));
                },

                async subscribe() {
                    this.busy = true;

                    try {
                        if ((await Notification.requestPermission()) !== 'granted') {
                            this.notify('Notificações bloqueadas', 'Libere as notificações deste site nas configurações do navegador.', 'warning');

                            return;
                        }

                        const registration = await navigator.serviceWorker.ready;
                        const subscription = await registration.pushManager.subscribe({
                            userVisibleOnly: true,
                            applicationServerKey: this.urlBase64ToUint8Array(config.publicKey),
                        });

                        const response = await fetch(config.url, {
                            method: 'POST',
                            headers: this.headers(),
                            body: JSON.stringify(subscription.toJSON()),
                        });

                        if (!response.ok) {
                            await subscription.unsubscribe();

                            throw new Error('Falha ao salvar a inscrição.');
                        }

                        this.subscribed = true;
                        this.notify('Notificações ativadas', 'Você será avisado sobre faturas e contas vencidas.');
                    } catch (error) {
                        this.notify('Não foi possível ativar', error.message, 'danger');
                    } finally {
                        this.busy = false;
                    }
                },

                async test() {
                    this.busy = true;

                    try {
                        const registration = await navigator.serviceWorker.ready;
                        const subscription = await registration.pushManager.getSubscription();

                        if (!subscription) {
                            this.subscribed = false;
                            this.notify('Dispositivo não inscrito', 'Ative as notificações novamente.', 'warning');

                            return;
                        }

                        const response = await fetch(config.testUrl, {
                            method: 'POST',
                            headers: this.headers(),
                            body: JSON.stringify({ endpoint: subscription.endpoint }),
                        });

                        const result = await response.json().catch(() => ({}));

                        if (!response.ok) {
                            if (response.status === 404) {
                                this.subscribed = false;
                            }

                            this.notify('Teste não enviado', result.message || 'Erro ' + response.status, 'danger');
                        } else if (result.removed > 0) {
                            this.subscribed = false;
                            await subscription.unsubscribe();
                            this.notify('Inscrição expirada', 'O serviço de push recusou este dispositivo. Ative as notificações novamente.', 'warning');
                        } else if (result.failed > 0) {
                            this.notify('Falha no envio', (result.errors || []).join(' | ') || 'O serviço de push recusou a mensagem.', 'danger');
                        } else {
                            this.notify('Teste enviado', 'A notificação deve aparecer em instantes neste dispositivo.');
                        }
                    } catch (error) {
                        this.notify('Não foi possível testar', error.message, 'danger');
                    } finally {
                        this.busy = false;
                    }
                },

                async unsubscribe() {
                    this.busy = true;

                    try {
                        const registration = await navigator.serviceWorker.ready;
                        const subscription = await registration.pushManager.getSubscription();

                        if (subscription) {
                            await fetch(config.url, {
                                method: 'DELETE',
                                headers: this.headers(),
                                body: JSON.stringify({ endpoint: subscription.endpoint }),
                            });

                            await subscription.unsubscribe();
                        }

                        this.subscribed = false;
                        this.notify('Notificações desativadas', '');
                    } catch (error) {
                        this.notify('Não foi possível desativar', error.message, 'danger');
                    } finally {
                        this.busy = false;
                    }
                },
            }));
        });
    </script>
@endif
