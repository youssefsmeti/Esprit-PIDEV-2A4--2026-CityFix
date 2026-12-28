(function () {
    'use strict';

    function toBase64Url(buffer) {
        var bytes = new Uint8Array(buffer);
        var binary = '';
        for (var i = 0; i < bytes.length; i++) {
            binary += String.fromCharCode(bytes[i]);
        }
        return btoa(binary).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/g, '');
    }

    function fromBase64Url(value) {
        var base64 = value.replace(/-/g, '+').replace(/_/g, '/');
        while (base64.length % 4) {
            base64 += '=';
        }
        var binary = atob(base64);
        var bytes = new Uint8Array(binary.length);
        for (var i = 0; i < binary.length; i++) {
            bytes[i] = binary.charCodeAt(i);
        }
        return bytes.buffer;
    }

    function decodeCredentialDescriptor(descriptor) {
        return Object.assign({}, descriptor, { id: fromBase64Url(descriptor.id) });
    }

    function decodeCreationOptions(options) {
        options.challenge = fromBase64Url(options.challenge);
        options.user.id = fromBase64Url(options.user.id);
        options.excludeCredentials = (options.excludeCredentials || []).map(decodeCredentialDescriptor);
        return options;
    }

    function decodeRequestOptions(options) {
        options.challenge = fromBase64Url(options.challenge);
        options.allowCredentials = (options.allowCredentials || []).map(decodeCredentialDescriptor);
        return options;
    }

    function credentialToJSON(credential) {
        if (typeof credential.toJSON === 'function') {
            return credential.toJSON();
        }

        var response = {
            clientDataJSON: toBase64Url(credential.response.clientDataJSON)
        };
        if (credential.response.attestationObject) {
            response.attestationObject = toBase64Url(credential.response.attestationObject);
            if (typeof credential.response.getTransports === 'function') {
                response.transports = credential.response.getTransports();
            }
        } else {
            response.authenticatorData = toBase64Url(credential.response.authenticatorData);
            response.signature = toBase64Url(credential.response.signature);
            response.userHandle = credential.response.userHandle
                ? toBase64Url(credential.response.userHandle)
                : null;
        }

        return {
            id: credential.id,
            rawId: toBase64Url(credential.rawId),
            type: credential.type,
            authenticatorAttachment: credential.authenticatorAttachment,
            response: response,
            clientExtensionResults: credential.getClientExtensionResults()
        };
    }

    async function postJSON(url, csrfToken, payload) {
        var response = await fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
            body: JSON.stringify(Object.assign({ csrf_token: csrfToken }, payload || {}))
        });
        var data;
        try {
            data = await response.json();
        } catch (error) {
            throw new Error('Le service Passkey a renvoyé une réponse invalide.');
        }
        if (!response.ok) {
            throw new Error(data.error || 'La demande Passkey a échoué.');
        }
        return data;
    }

    function setMessage(container, message) {
        var output = container.querySelector('.js-passkey-message');
        if (output) {
            output.textContent = message;
        }
    }

    function setBusy(button, busy) {
        button.disabled = busy;
        if (busy) {
            button.setAttribute('aria-busy', 'true');
        } else {
            button.removeAttribute('aria-busy');
        }
    }

    var supported = window.isSecureContext
        && window.PublicKeyCredential
        && navigator.credentials
        && typeof navigator.credentials.create === 'function'
        && typeof navigator.credentials.get === 'function';

    document.querySelectorAll('[data-passkey-login], [data-passkey-profile]').forEach(function (container) {
        var button = container.querySelector('.js-passkey-login, .js-passkey-register');
        if (!button) {
            return;
        }
        if (!supported) {
            button.disabled = true;
            setMessage(container, 'Les Passkeys nécessitent un navigateur compatible et une connexion sécurisée HTTPS (ou localhost).');
            return;
        }

        button.addEventListener('click', async function () {
            setBusy(button, true);
            setMessage(container, '');
            try {
                if (container.hasAttribute('data-passkey-login')) {
                    var login = await postJSON(container.dataset.optionsUrl, container.dataset.csrfToken);
                    var assertion = await navigator.credentials.get({
                        publicKey: decodeRequestOptions(login.publicKey)
                    });
                    if (!assertion) {
                        throw new Error('Aucune Passkey n’a été sélectionnée.');
                    }
                    await postJSON(container.dataset.verifyUrl, container.dataset.csrfToken, {
                        credential: credentialToJSON(assertion)
                    });
                    window.location.reload();
                } else {
                    var registration = await postJSON(container.dataset.optionsUrl, container.dataset.csrfToken);
                    var attestation = await navigator.credentials.create({
                        publicKey: decodeCreationOptions(registration.publicKey)
                    });
                    if (!attestation) {
                        throw new Error('Aucune Passkey n’a été créée.');
                    }
                    await postJSON(container.dataset.verifyUrl, container.dataset.csrfToken, {
                        credential: credentialToJSON(attestation)
                    });
                    window.location.reload();
                }
            } catch (error) {
                setMessage(container, error && error.message
                    ? error.message
                    : 'La demande Passkey a été annulée ou a échoué.');
                setBusy(button, false);
            }
        });
    });
}());
