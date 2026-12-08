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

        // Navigation manuelle du carrousel d'accueil.
        document.querySelectorAll('[data-carousel]').forEach(function (carousel) {
            var slides = carousel.querySelectorAll('[data-carousel-slide]');
            var controls = carousel.querySelector('[data-carousel-controls]');
            var indicators = carousel.querySelectorAll('[data-carousel-indicator]');
            var previous = carousel.querySelector('[data-carousel-prev]');
            var next = carousel.querySelector('[data-carousel-next]');
            var activeIndex = 0;

            if (slides.length < 2 || !controls) {
                return;
            }

            slides.forEach(function (slide, index) {
                if (slide.classList.contains('is-active')) {
                    activeIndex = index;
                }
            });
            controls.hidden = false;

            var showSlide = function (index) {
                activeIndex = (index + slides.length) % slides.length;
                slides.forEach(function (slide, slideIndex) {
                    var active = slideIndex === activeIndex;
                    slide.classList.toggle('is-active', active);
                    slide.setAttribute('aria-hidden', active ? 'false' : 'true');
                });
                indicators.forEach(function (indicator, indicatorIndex) {
                    var active = indicatorIndex === activeIndex;
                    indicator.classList.toggle('is-active', active);
                    if (active) {
                        indicator.setAttribute('aria-current', 'true');
                    } else {
                        indicator.removeAttribute('aria-current');
                    }
                });
            };

            if (previous) {
                previous.addEventListener('click', function () {
                    showSlide(activeIndex - 1);
                });
            }
            if (next) {
                next.addEventListener('click', function () {
                    showSlide(activeIndex + 1);
                });
            }
            indicators.forEach(function (indicator, index) {
                indicator.addEventListener('click', function () {
                    showSlide(index);
                });
            });
        });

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

        // Mise à jour dynamique des champs de pièces justificatives lors du choix du type de document
        var typeSelect = document.getElementById('document_type_id');
        var slotContainer = document.getElementById('cf-request-attachments-list');
        if (typeSelect && slotContainer && typeSelect.hasAttribute('data-required-map')) {
            var requiredMap = {};
            try {
                requiredMap = JSON.parse(typeSelect.getAttribute('data-required-map') || '{}');
            } catch (e) {
                requiredMap = {};
            }

            var renderSlots = function () {
                var typeId = typeSelect.value;
                var list = Array.isArray(requiredMap[typeId]) ? requiredMap[typeId] : [];
                while (slotContainer.firstChild) {
                    slotContainer.removeChild(slotContainer.firstChild);
                }
                if (list.length === 0) {
                    var hint = document.createElement('p');
                    hint.className = 'cf-text-sm cf-text-muted cf-mb-0';
                    hint.textContent = typeId
                        ? 'Aucune pièce obligatoire prédéfinie pour ce type de document.'
                        : 'Sélectionnez un type de document pour afficher les pièces justificatives attendues.';
                    slotContainer.appendChild(hint);
                    return;
                }
                list.forEach(function (labelText, idx) {
                    var field = document.createElement('div');
                    field.className = 'cf-field cf-upload-slot';

                    var label = document.createElement('label');
                    label.className = 'cf-label';
                    label.setAttribute('for', 'attachment-slot-' + idx);
                    label.textContent = labelText;

                    var input = document.createElement('input');
                    input.className = 'cf-input';
                    input.type = 'file';
                    input.id = 'attachment-slot-' + idx;
                    input.name = 'attachments[' + idx + ']';
                    input.accept = '.pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png';

                    field.appendChild(label);
                    field.appendChild(input);
                    slotContainer.appendChild(field);
                });
            };

            typeSelect.addEventListener('change', renderSlots);
        }
    });
})();
