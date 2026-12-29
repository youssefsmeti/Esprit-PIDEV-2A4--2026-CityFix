/* ==========================================================================
   CITYFIX — main.js (Front Office et Back Office)
   - masque le spinner une fois la page chargée ;
   - menu mobile de la navbar ;
   - bouton « Retour en haut » ;
   - confirmation avant les actions sensibles (formulaires data-confirm).
   Aucun script en ligne dans le HTML (Content-Security-Policy).
   ========================================================================== */
(function () {
    'use strict';

    // Spinner (atelier, étape 4)
    window.addEventListener('load', function () {
        var spinner = document.getElementById('cf-spinner');
        if (spinner) {
            spinner.classList.add('is-hidden');
        }
    });

    document.addEventListener('DOMContentLoaded', function () {
        // Menu mobile de la navbar
        var toggle = document.querySelector('[data-nav-toggle]');
        var menu = document.getElementById('cf-nav-menu');
        if (toggle && menu) {
            toggle.addEventListener('click', function () {
                var open = menu.classList.toggle('is-open');
                toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
                toggle.setAttribute('aria-label', open ? 'Fermer le menu' : 'Ouvrir le menu');
            });
            document.addEventListener('keydown', function (event) {
                if (event.key === 'Escape' && menu.classList.contains('is-open')) {
                    menu.classList.remove('is-open');
                    toggle.setAttribute('aria-expanded', 'false');
                    toggle.focus();
                }
            });
        }

        // Bouton « Retour en haut »
        var backToTop = document.querySelector('[data-back-to-top]');
        if (backToTop) {
            var onScroll = function () {
                backToTop.classList.toggle('is-visible', window.scrollY > 400);
            };
            window.addEventListener('scroll', onScroll, { passive: true });
            onScroll();
        }

        // Confirmation des actions sensibles (désactivation, suppression, permissions)
        document.querySelectorAll('form[data-confirm]').forEach(function (form) {
            form.addEventListener('submit', function (event) {
                if (!window.confirm(form.getAttribute('data-confirm'))) {
                    event.preventDefault();
                }
            });
        });

        // Actualise les pièces attendues selon le type de document sélectionné.
        var typeSelect = document.getElementById('document_type_id');
        var slotContainer = document.getElementById('cf-request-attachments-list');
        if (typeSelect && slotContainer && typeSelect.hasAttribute('data-required-map')) {
            var requiredMap;
            try {
                requiredMap = JSON.parse(typeSelect.getAttribute('data-required-map') || '{}');
            } catch (error) {
                console.error('Impossible de lire la liste des pièces requises.', error);
                return;
            }
            if (!requiredMap || typeof requiredMap !== 'object' || Array.isArray(requiredMap)) {
                console.error('La liste des pièces requises doit être un objet JSON.');
                return;
            }
            typeSelect.addEventListener('change', function () {
                var labels = Array.isArray(requiredMap[typeSelect.value])
                    ? requiredMap[typeSelect.value]
                    : [];
                while (slotContainer.firstChild) {
                    slotContainer.removeChild(slotContainer.firstChild);
                }

                if (labels.length === 0) {
                    var hint = document.createElement('p');
                    hint.className = 'cf-text-sm cf-text-muted cf-mb-0';
                    hint.textContent = typeSelect.value
                        ? 'Aucune pièce obligatoire prédéfinie pour ce type de document.'
                        : 'Sélectionnez un type de document pour afficher les pièces justificatives attendues.';
                    slotContainer.appendChild(hint);
                    return;
                }

                labels.forEach(function (labelText, index) {
                    var field = document.createElement('div');
                    field.className = 'cf-field cf-upload-slot';

                    var label = document.createElement('label');
                    label.className = 'cf-label';
                    label.htmlFor = 'attachment-slot-' + index;
                    label.textContent = labelText;

                    var input = document.createElement('input');
                    input.className = 'cf-input';
                    input.type = 'file';
                    input.id = 'attachment-slot-' + index;
                    input.name = 'attachments[' + index + ']';
                    input.accept = '.pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png';

                    field.appendChild(label);
                    field.appendChild(input);
                    slotContainer.appendChild(field);
                });
            });
        }
    });
})();
