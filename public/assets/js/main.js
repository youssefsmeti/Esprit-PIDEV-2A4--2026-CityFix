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

        // Compteur indicatif du message de demande de réservation.
        var marketMessage = document.getElementById('message');
        var characterCounter = document.querySelector('[data-character-counter]');
        if (marketMessage && characterCounter) {
            var updateCharacterCounter = function () {
                characterCounter.textContent = marketMessage.value.length + ' / '
                    + marketMessage.maxLength + ' caractères';
            };
            marketMessage.addEventListener('input', updateCharacterCounter);
            updateCharacterCounter();
        }

        // Met à jour le récapitulatif lors du changement d'emplacement d'une demande.
        var locationSelect = document.getElementById('location_id');
        var summaryMarket = document.querySelector('[data-summary-market]');
        var summaryLocation = document.querySelector('[data-summary-location]');
        var summaryStatus = document.querySelector('[data-summary-status]');
        if (locationSelect && summaryMarket && summaryLocation && summaryStatus) {
            var updateLocationSummary = function () {
                var option = locationSelect.options[locationSelect.selectedIndex];
                if (!option) {
                    return;
                }
                var available = option.getAttribute('data-availability') === 'disponible';
                summaryMarket.textContent = option.getAttribute('data-market') || '';
                summaryLocation.textContent = option.getAttribute('data-location') || '';
                summaryStatus.textContent = available ? 'Disponible' : 'Indisponible';
                summaryStatus.classList.toggle('cf-badge--success', available);
                summaryStatus.classList.toggle('cf-badge--warning', !available);
            };
            locationSelect.addEventListener('change', updateLocationSummary);
            updateLocationSummary();
        }

        // Dépôt direct et nom/taille des fichiers sur les emplacements de justificatifs.
        var formatUploadSize = function (bytes) {
            if (bytes < 1024) {
                return bytes + (bytes === 1 ? ' octet' : ' octets');
            }
            if (bytes < 1024 * 1024) {
                return Math.round(bytes / 1024) + ' Ko';
            }
            return (bytes / (1024 * 1024)).toFixed(2).replace('.', ',') + ' Mo';
        };
        var wireUploadDropzone = function (dropzone) {
            var input = dropzone.querySelector('[data-file-input]');
            var name = dropzone.querySelector('[data-file-name]');
            var size = dropzone.querySelector('[data-file-size]');
            if (!input || !name || !size || dropzone.hasAttribute('data-file-dropzone-ready')) {
                return;
            }
            dropzone.setAttribute('data-file-dropzone-ready', 'true');

            var updateFileInfo = function () {
                var file = input.files && input.files.length ? input.files[0] : null;
                name.textContent = file ? file.name : 'Aucun fichier sélectionné';
                size.textContent = file ? formatUploadSize(file.size) + ' · limite 5 Mo' : 'PDF, JPG ou PNG · 5 Mo maximum';
            };
            input.addEventListener('change', updateFileInfo);
            ['dragenter', 'dragover'].forEach(function (eventName) {
                dropzone.addEventListener(eventName, function (event) {
                    event.preventDefault();
                    dropzone.classList.add('is-dragover');
                    if (event.dataTransfer) {
                        event.dataTransfer.dropEffect = 'copy';
                    }
                });
            });
            dropzone.addEventListener('dragleave', function (event) {
                if (!event.relatedTarget || !dropzone.contains(event.relatedTarget)) {
                    dropzone.classList.remove('is-dragover');
                }
            });
            dropzone.addEventListener('drop', function (event) {
                event.preventDefault();
                dropzone.classList.remove('is-dragover');
                if (event.dataTransfer && event.dataTransfer.files && event.dataTransfer.files.length) {
                    var droppedFiles = event.dataTransfer.files;
                    if (droppedFiles.length === 1) {
                        input.files = droppedFiles;
                    } else if (typeof DataTransfer !== 'undefined') {
                        var singleFileTransfer = new DataTransfer();
                        singleFileTransfer.items.add(droppedFiles[0]);
                        input.files = singleFileTransfer.files;
                    } else {
                        name.textContent = 'Déposez un seul fichier à la fois';
                        size.textContent = 'Ou cliquez pour sélectionner un seul fichier.';
                        return;
                    }
                    updateFileInfo();
                    if (droppedFiles.length > 1) {
                        size.textContent = formatUploadSize(droppedFiles[0].size)
                            + ' · seul le premier de ' + droppedFiles.length + ' fichiers a été retenu';
                    }
                }
            });
        };
        document.querySelectorAll('[data-file-dropzone]').forEach(wireUploadDropzone);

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

                    var dropzone = document.createElement('label');
                    dropzone.className = 'cf-upload-dropzone';
                    dropzone.setAttribute('for', 'attachment-slot-' + idx);
                    dropzone.setAttribute('data-file-dropzone', '');

                    var fileIcon = document.createElement('span');
                    fileIcon.className = 'cf-upload-dropzone__icon';
                    fileIcon.setAttribute('aria-hidden', 'true');

                    var copy = document.createElement('span');
                    copy.className = 'cf-upload-dropzone__copy';
                    var prompt = document.createElement('strong');
                    prompt.textContent = 'Glissez-déposez un fichier';
                    var browse = document.createElement('span');
                    browse.textContent = 'ou cliquez pour le sélectionner';
                    copy.appendChild(prompt);
                    copy.appendChild(browse);

                    var meta = document.createElement('span');
                    meta.className = 'cf-upload-dropzone__meta';
                    meta.setAttribute('aria-live', 'polite');
                    var fileName = document.createElement('span');
                    fileName.setAttribute('data-file-name', '');
                    fileName.textContent = 'Aucun fichier sélectionné';
                    var fileSize = document.createElement('span');
                    fileSize.setAttribute('data-file-size', '');
                    fileSize.textContent = 'PDF, JPG ou PNG · 5 Mo maximum';
                    meta.appendChild(fileName);
                    meta.appendChild(fileSize);

                    var input = document.createElement('input');
                    input.className = 'cf-upload-input';
                    input.type = 'file';
                    input.id = 'attachment-slot-' + idx;
                    input.name = 'attachments[' + idx + ']';
                    input.accept = '.pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png';
                    input.setAttribute('data-file-input', '');

                    dropzone.appendChild(fileIcon);
                    dropzone.appendChild(copy);
                    dropzone.appendChild(meta);
                    dropzone.appendChild(input);
                    field.appendChild(label);
                    field.appendChild(dropzone);
                    slotContainer.appendChild(field);
                    wireUploadDropzone(dropzone);
                });
            };

            typeSelect.addEventListener('change', renderSlots);
        }
    });
})();
