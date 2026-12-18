/* assets/app.js */

document.addEventListener('DOMContentLoaded', () => {

    // ==========================================
    // 0. TOASTS (messages de confirmation / d'erreur)
    // ==========================================
    // Les messages flash sont rendus par le serveur (base.html.twig) ; la disparition automatique est gérée en CSS.
    // Ici : fermeture, retrait du DOM, pause quand l'onglet est masqué et toasts créés par le JS (ex. like refusé).
    const toastRegion = document.getElementById('toasts');
    const toastTemplate = document.getElementById('toast-template');
    const TOAST_LONG = 60; // même seuil que _toast.html.twig : au-delà, affichage plus long
    const TOAST_MAX = 3;

    function showToast(message, type = 'success') {
        if (!toastRegion || !toastTemplate) return;
        // Pas de doublon : un message identique encore affiché est remplacé (son minuteur repart de zéro)
        toastRegion.querySelectorAll('.toast').forEach((toast) => {
            if (toast.querySelector('.toast__text')?.textContent === message) toast.remove();
        });

        const toast = toastTemplate.content.firstElementChild.cloneNode(true);
        toast.className = `toast toast--${type} toast--auto`;
        // Les erreurs côté JS (ex. like refusé) disparaissent aussi, mais restent plus longtemps
        if (type === 'error' || message.length > TOAST_LONG) toast.classList.add('toast--long');
        toast.setAttribute('role', type === 'error' ? 'alert' : 'status');
        toast.querySelector('.toast__text').textContent = message;
        toastRegion.append(toast);

        // Au plus 3 messages à l'écran : les plus anciens s'en vont
        const visible = [...toastRegion.querySelectorAll('.toast:not(.is-leaving)')];
        visible.slice(0, Math.max(0, visible.length - TOAST_MAX)).forEach(dismissToast);
    }

    function dismissToast(toast) {
        if (!toast || toast.classList.contains('is-leaving')) return;
        // Le focus était sur la croix : il revient au début du contenu au lieu de se perdre
        if (toast.contains(document.activeElement)) document.getElementById('main')?.focus({ preventScroll: true });
        toast.classList.add('is-leaving');
        // Retrait après l'animation de sortie (même si les animations sont désactivées)
        setTimeout(() => toast.remove(), 200);
    }

    if (toastRegion) {
        // Fin de l'affichage automatique : le toast quitte le DOM
        toastRegion.addEventListener('animationend', (e) => {
            if (e.animationName === 'toast-out' && e.target.classList.contains('toast')) e.target.remove();
        });
        // Onglet en arrière-plan : les messages attendent le retour de l'utilisateur
        const syncToastPause = () => toastRegion.classList.toggle('is-paused', document.hidden);
        document.addEventListener('visibilitychange', syncToastPause);
        syncToastPause();
    }

    // ==========================================
    // 1. ÉLÉMENTS PRINCIPAUX DES MODALES
    // ==========================================
    const reviewModal = document.getElementById('review-modal');
    const modalTitle = document.getElementById('modal-title');
    const modalBody = document.getElementById('modal-body');
    const logoutModal = document.getElementById('logout-modal');

    // Déclencheurs d'ouverture pour la création de review (supporte les deux ID possibles)
    const btnOpenReview = document.getElementById('btn-open-review') || document.getElementById('open-new-review-modal');

    if (btnOpenReview && reviewModal) {
        btnOpenReview.addEventListener('click', () => {
            if (modalTitle) modalTitle.innerText = 'Nouvelle critique';
            openModal(reviewModal);
            loadModalContent('/modal/search-form');
        });
    }

    // ==========================================
    // 2. MODALE « À PROPOS / AIDE »
    // ==========================================
    const btnAbout = document.getElementById('btn-about-trigger') || document.getElementById('floating-help-btn');
    const aboutModal = document.getElementById('about-modal') || document.getElementById('help-modal');
    const btnCloseAbout = document.getElementById('btn-close-about') || document.getElementById('close-help-modal');

    if (btnAbout && aboutModal) {
        btnAbout.addEventListener('click', () => openModal(aboutModal));
    }

    if (btnCloseAbout && aboutModal) {
        btnCloseAbout.addEventListener('click', () => closeModal(aboutModal));
    }

    // ==========================================
    // 2 bis. POP-UP « BÊTA FERMÉE » (une seule fois par appareil)
    // ==========================================
    const betaModal = document.querySelector('[data-beta-notice]');
    if (betaModal) {
        const BETA_KEY = 'album-list:beta-notice-seen';
        let seen = false;
        try {
            seen = localStorage.getItem(BETA_KEY) === '1';
        } catch (err) { /* stockage indisponible : la pop-up s'affichera à chaque visite */ }

        if (!seen) {
            openModal(betaModal);
            betaModal.querySelector('.beta-notice__ok')?.focus();
        }
        // Fermeture par le bouton, la croix ou Échap : on ne la remontre plus
        betaModal.addEventListener('close', () => {
            try {
                localStorage.setItem(BETA_KEY, '1');
            } catch (err) { /* stockage indisponible */ }
        });
    }

    // ==========================================
    // 3. DÉLÉGATION GLOBALE DES CLICS (Modales & Likes)
    // ==========================================
    document.addEventListener('click', async (e) => {

        // --- 3.0. Boutons de fermeture des modales et des toasts ---
        const btnClose = e.target.closest('[data-close-dialog]');
        if (btnClose) {
            closeModal(document.getElementById(btnClose.dataset.closeDialog));
            return;
        }
        const btnToastClose = e.target.closest('[data-toast-close]');
        if (btnToastClose) {
            dismissToast(btnToastClose.closest('.toast'));
            return;
        }

        // --- 3.0 bis. Déconnexion : confirmation dans une fenêtre (« Annuler » a le focus) ---
        const logoutLink = e.target.closest('[data-logout-confirm]');
        if (logoutLink && logoutModal) {
            e.preventDefault();
            openModal(logoutModal);
            return;
        }

        // --- 3.1. Modifier une review ---
        const btnEdit = e.target.closest('.btn-edit-review');
        if (btnEdit && reviewModal) {
            if (modalTitle) modalTitle.innerText = 'Modifier la critique';
            openModal(reviewModal);
            loadModalContent(`/modal/edit/${btnEdit.getAttribute('data-id')}`);
            return;
        }

        // --- 3.2. Choisir un album / Écrire une review ---
        const btnChoose = e.target.closest('.btn-choose-album');
        if (btnChoose && reviewModal) {
            if (modalTitle) modalTitle.innerText = 'Nouvelle critique';
            openModal(reviewModal);
            loadModalContent(`/modal/write/${btnChoose.getAttribute('data-spotify-id')}`);
            return;
        }

        // --- 3.2 bis. Recherche sans résultat : écrire la première critique (recherche Spotify pré-remplie) ---
        const btnWriteFromSearch = e.target.closest('.btn-write-from-search');
        if (btnWriteFromSearch && reviewModal) {
            if (modalTitle) modalTitle.innerText = 'Nouvelle critique';
            openModal(reviewModal);
            loadModalContent(`/modal/search-results?q=${encodeURIComponent(btnWriteFromSearch.dataset.q || '')}`);
            return;
        }

        // --- 3.3. Bouton Retour dans la recherche ---
        if (e.target.id === 'btn-back-search') {
            if (modalTitle) modalTitle.innerText = 'Nouvelle critique';
            loadModalContent('/modal/search-form');
            return;
        }

        // --- 3.4. Historique des révisions ---
        const btnHistory = e.target.closest('.btn-history-review');
        if (btnHistory && reviewModal) {
            if (modalTitle) modalTitle.innerText = 'Historique des révisions';
            openModal(reviewModal);
            loadModalContent(`/modal/history/${btnHistory.getAttribute('data-id')}`);
            return;
        }

        // --- 3.4 bis. Albums épinglés : choisir un album (carte « + »), épingler / modifier, changer l'ordre ---
        const btnPinPicker = e.target.closest('[data-pin-picker]');
        if (btnPinPicker && reviewModal) {
            if (modalTitle) modalTitle.innerText = 'Épingler un album';
            openModal(reviewModal);
            loadModalContent('/modal/pin');
            return;
        }
        // Paramètres du compte : le <details> s'ouvre après le clic, on place alors le curseur dans le premier champ
        const rowSummary = e.target.closest('.settings-row > summary');
        if (rowSummary) {
            requestAnimationFrame(() => {
                if (rowSummary.parentElement.open) rowSummary.parentElement.querySelector('.form-input')?.focus();
            });
            return;
        }
        const btnPinsToggle = e.target.closest('[data-pins-toggle]');
        if (btnPinsToggle) {
            const open = btnPinsToggle.closest('.pins-section').classList.toggle('is-open');
            btnPinsToggle.setAttribute('aria-expanded', String(open));
            return;
        }
        const btnPinOpen = e.target.closest('[data-pin-open]');
        if (btnPinOpen && pinModal) {
            openPinSheet(btnPinOpen.closest('[data-pin-id]'));
            return;
        }
        const btnPin = e.target.closest('[data-pin-album]');
        if (btnPin && reviewModal) {
            if (pinModal?.contains(btnPin)) closeModal(pinModal);
            if (modalTitle) modalTitle.innerText = btnPin.dataset.modalTitle;
            openModal(reviewModal);
            loadModalContent(`/modal/pin/${btnPin.dataset.pinAlbum}${'pinFromPicker' in btnPin.dataset ? '?picker=1' : ''}`);
            return;
        }
        const btnPinMove = e.target.closest('[data-pin-move]');
        if (btnPinMove) {
            movePin(btnPinMove);
            return;
        }

        // --- 3.4 ter. Affichage en grille ou en liste (Ctrl / Cmd + clic : nouvel onglet, comme tout lien) ---
        const viewLink = e.target.closest('[data-view-link]');
        if (viewLink && !e.ctrlKey && !e.metaKey && !e.shiftKey) {
            e.preventDefault();
            if (!viewLink.hasAttribute('aria-current')) switchReviewView(viewLink.href);
            return;
        }

        // --- 3.4 quater. « Voir plus de critiques » ---
        const moreLink = e.target.closest('[data-load-more]');
        if (moreLink && !e.ctrlKey && !e.metaKey && !e.shiftKey) {
            e.preventDefault();
            loadMoreReviews(moreLink);
            return;
        }

        // --- 3.5. « Écouter » : choix de la plateforme ---
        const btnListen = e.target.closest('[data-listen]');
        if (btnListen && listenModal) {
            e.preventDefault();
            openListenModal(btnListen.dataset);
            return;
        }
        if (e.target.closest('.listen-link') && listenModal) {
            closeModal(listenModal);
            return;
        }

        // --- 3.5 bis. Sélecteur d'étoiles (formulaires d'écriture / édition) ---
        const starBtn = e.target.closest('.star-picker__half');
        if (starBtn) {
            pickRating(starBtn.closest('.star-field'), Number(starBtn.dataset.value));
            return;
        }

        // --- 3.6. Critique entière : « Voir tout » (cartes) et « Lire » (liste) ---
        const btnRead = e.target.closest('[data-review-read]');
        if (btnRead && reviewModal) {
            if (modalTitle) modalTitle.innerText = 'Critique';
            openModal(reviewModal);
            loadModalContent(`/modal/review/${btnRead.dataset.reviewRead}`);
            return;
        }

        // --- 3.7. Likes : réponse immédiate (cœur + compteur), annulée si le serveur refuse ---
        const btnLike = e.target.closest('.like-btn');
        if (btnLike) {
            e.preventDefault();

            // Le jeton n'existe que pour un utilisateur connecté : un visiteur doit d'abord se connecter
            const csrf = document.querySelector('meta[name="csrf-like"]');
            if (!csrf) {
                window.location.href = '/login';
                return;
            }

            if (btnLike.dataset.loading === 'true') return;
            btnLike.dataset.loading = 'true';

            const countSpan = btnLike.querySelector('.like-count');
            const wasLiked = btnLike.classList.contains('is-liked');
            const previousCount = Number(countSpan ? countSpan.textContent : 0) || 0;
            setLikeState(btnLike, !wasLiked, Math.max(0, previousCount + (wasLiked ? -1 : 1)), true);

            let refusal = null;
            try {
                const response = await fetch(btnLike.dataset.url, {
                    method: 'POST',
                    headers: { 'X-CSRF-Token': csrf.content }
                });

                if (response.status === 401) {
                    window.location.href = '/login';
                    return;
                }

                const data = await response.json().catch(() => ({}));
                if (response.ok && typeof data.isLiked === 'boolean') {
                    // Le serveur fait foi (ex. like donné entre-temps depuis un autre onglet)
                    setLikeState(btnLike, data.isLiked, data.count, false);
                } else if (response.status === 403) {
                    refusal = 'Ta session a expiré : recharge la page pour liker.';
                } else {
                    refusal = data.error || 'Le like n\'a pas pu être enregistré, réessaie.';
                }
            } catch (err) {
                refusal = 'Connexion impossible : ton like n\'a pas été enregistré.';
            } finally {
                delete btnLike.dataset.loading;
            }

            if (refusal) {
                setLikeState(btnLike, wasLiked, previousCount, false);
                replayAnimation(btnLike, 'is-refused');
                showToast(refusal, 'error');
            }
        }
    });

    // ==========================================
    // 4. DÉLÉGATION GLOBALE DES SOUMISSIONS DE FORMULAIRES
    // ==========================================
    document.body.addEventListener('submit', (e) => {
        // Envoi déjà en cours (double clic, Entrée répétée) : ignoré
        if (e.target.dataset.submitting === 'true') {
            e.preventDefault();
            return;
        }

        // Confirmation avant les actions destructrices (ex. suppression d'une critique) : sur le formulaire ou le bouton cliqué
        const confirmMessage = e.submitter?.dataset.confirm || e.target.dataset.confirm;
        if (confirmMessage && !confirm(confirmMessage)) {
            e.preventDefault();
            return;
        }

        if (e.target.id === 'modal-search-form') {
            e.preventDefault();
            const q = new FormData(e.target).get('q');
            loadModalContent(`/modal/search-results?q=${encodeURIComponent(q)}`);
        }

        if (e.target.id === 'modal-write-form' || e.target.id === 'modal-edit-form') {
            e.preventDefault();
            // « Brouillon » : la note et le texte sont facultatifs
            const submitter = e.submitter || null;
            const isDraft = Boolean(submitter && submitter.classList.contains('btn-save-draft'));
            const ratingInput = e.target.querySelector('.rating-input');
            if (!isDraft && ratingInput && !ratingInput.value) {
                const errors = e.target.querySelector('.star-field .form-errors');
                if (errors) errors.textContent = 'Choisis une note.';
                return;
            }
            handleAjaxFormPost(e.target, submitter);
        }

        if (e.target.id === 'modal-pin-form') {
            e.preventDefault();
            handleAjaxFormPost(e.target, e.submitter || null);
        }

        // Formulaires classiques (connexion, profil, suppression…) : la page suivante se charge
        if (!e.defaultPrevented) markFormBusy(e.target, e.submitter || null);
    });

    // Retour arrière depuis le cache du navigateur : les formulaires ne doivent pas rester « en cours d'envoi »
    window.addEventListener('pageshow', (e) => {
        if (!e.persisted) return;
        document.querySelectorAll('form[data-submitting="true"]').forEach((form) => {
            if (!form.closest('.app-modal')) resetFormBusy(form);
        });
    });

    // ==========================================
    // 4 bis. CLAVIER : flèches dans le sélecteur d'étoiles
    // ==========================================
    document.addEventListener('keydown', (e) => {
        const half = e.target.closest('.star-picker__half');
        if (!half) return;

        const current = Number(half.dataset.value);
        const next = {
            ArrowRight: current + 1,
            ArrowUp: current + 1,
            ArrowLeft: current - 1,
            ArrowDown: current - 1,
            Home: 1,
            End: 10,
        }[e.key];
        if (next === undefined) return;

        e.preventDefault();
        const value = Math.min(10, Math.max(1, next));
        const field = half.closest('.star-field');
        pickRating(field, value);
        const target = field.querySelector(`.star-picker__half[data-value="${value}"]`);
        if (target) target.focus();
    });

    // ==========================================
    // 4 ter. CLAVIER : Entrée valide les zones de texte courtes (Maj+Entrée = retour à la ligne)
    // ==========================================
    // Les champs d'une ligne valident déjà leur formulaire avec Entrée (comportement natif).
    // La critique n'est pas concernée : Entrée y fait toujours un retour à la ligne.
    document.addEventListener('keydown', (e) => {
        const area = e.target.closest('textarea[data-submit-on-enter]');
        if (!area || e.key !== 'Enter' || e.shiftKey || e.isComposing) return;
        e.preventDefault();
        if (area.form) area.form.requestSubmit();
    });

    // ==========================================
    // 5. FERMETURE AU CLIC SUR L'ARRIÈRE-PLAN (Backdrop)
    // ==========================================
    // Le clic doit commencer ET finir hors de la fenêtre : sélectionner du texte dans la critique
    // et relâcher la souris à l'extérieur ne ferme plus la modale.
    document.querySelectorAll('dialog').forEach((dialog) => {
        const isOutside = (e) => {
            const rect = dialog.getBoundingClientRect();
            return e.clientY < rect.top || e.clientY > rect.bottom || e.clientX < rect.left || e.clientX > rect.right;
        };
        let pressedOutside = false;

        dialog.addEventListener('pointerdown', (e) => {
            pressedOutside = e.target === dialog && isOutside(e);
        });
        dialog.addEventListener('click', (e) => {
            const shouldClose = pressedOutside && e.target === dialog && isOutside(e);
            pressedOutside = false;
            // Un texte en cours d'écriture (critique, album épinglé) ne se ferme jamais par un clic extérieur
            if (shouldClose && !dialog.querySelector('.review-form, .pin-form')) {
                closeModal(dialog);
            }
        });
    });

    // ==========================================
    // 5 bis. BROUILLONS DES CRITIQUES (sauvegardés sur l'appareil)
    // ==========================================
    // Texte et note sont enregistrés à chaque modification et restaurés à la réouverture du formulaire ;
    // le brouillon n'est effacé qu'une fois la critique publiée.
    const DRAFT_PREFIX = 'album-list:draft:';

    function draftKey(form) {
        return DRAFT_PREFIX + new URL(form.action, window.location.href).pathname;
    }

    function saveDraft(form) {
        const content = form.querySelector('textarea');
        const rating = form.querySelector('.rating-input');
        const savedAt = Date.now();
        try {
            localStorage.setItem(draftKey(form), JSON.stringify({
                content: content ? content.value : '',
                rating: rating ? rating.value : '',
                savedAt,
            }));
            showAutosaveStatus(form, savedAt);
        } catch (err) {
            // Stockage indisponible (navigation privée…) : pas de brouillon, sans bloquer l'écriture
            showAutosaveStatus(form, null);
        }
    }

    // « Enregistré sur cet appareil · 14:32 » sous le texte, mis à jour après une courte pause de frappe
    const autosaveTimers = new WeakMap();

    function showAutosaveStatus(form, savedAt) {
        const status = form.querySelector('[data-autosave-status]');
        if (!status) return;
        clearTimeout(autosaveTimers.get(status));
        if (!savedAt) {
            status.textContent = 'Sauvegarde automatique indisponible sur cet appareil';
            status.classList.add('is-visible', 'is-warning');
            return;
        }
        autosaveTimers.set(status, setTimeout(() => {
            const time = new Date(savedAt).toLocaleTimeString('fr-FR', { hour: '2-digit', minute: '2-digit' });
            status.textContent = `Enregistré sur cet appareil · ${time}`;
            status.classList.remove('is-warning');
            status.classList.add('is-visible');
        }, 600));
    }

    function clearDraft(form) {
        try {
            localStorage.removeItem(draftKey(form));
        } catch (err) { /* stockage indisponible */ }
    }

    function restoreDraft(form) {
        let draft = null;
        try {
            draft = JSON.parse(localStorage.getItem(draftKey(form)) || 'null');
        } catch (err) { /* stockage indisponible ou brouillon illisible */ }
        if (!draft || (!draft.content && !draft.rating)) return;

        // Un brouillon enregistré sur le serveur plus récent (ex. depuis un autre appareil) l'emporte
        const serverDraftAt = Number(form.dataset.serverDraftAt || 0) * 1000;
        if (serverDraftAt && (!draft.savedAt || draft.savedAt <= serverDraftAt)) {
            clearDraft(form);
            return;
        }
        form.querySelector('.draft-note')?.remove();

        const content = form.querySelector('textarea');
        const field = form.querySelector('.star-field');
        if (content && draft.content) {
            content.value = draft.content;
            updateCharCount(content);
        }
        if (field && draft.rating) setStarRating(field, Number(draft.rating));
        if (draft.savedAt) showAutosaveStatus(form, draft.savedAt);

        const note = document.createElement('p');
        note.className = 'draft-note';
        note.setAttribute('role', 'status');
        note.textContent = 'Brouillon restauré : tu reprends là où tu t\'étais arrêté.';
        form.prepend(note);
    }

    document.addEventListener('input', (e) => {
        if (e.target.matches('textarea[data-char-count]')) updateCharCount(e.target, true);
        const form = e.target.closest('.review-form');
        if (form) saveDraft(form);
    });

    // ==========================================
    // 5 ter. COMPTEURS DE CARACTÈRES (critique, bio)
    // ==========================================
    // « 128 / 3000 » sous le champ : jaune à 90 % de la limite, rouge une fois atteinte.
    const countAnnouncers = new WeakMap();

    function updateCharCount(area, announce = false) {
        const meta = area.parentElement ? area.parentElement.querySelector('.field-meta') : null;
        const counter = meta ? meta.querySelector('.char-count') : null;
        const max = area.maxLength;
        if (!counter || max <= 0) return;

        const length = area.value.length;
        const value = counter.querySelector('[data-char-count-value]');
        if (value) value.textContent = String(length);
        counter.classList.toggle('is-near', length >= max * 0.9 && length < max);
        counter.classList.toggle('is-full', length >= max);

        // Lecteurs d'écran : caractères restants annoncés à l'approche de la limite, après une pause de frappe
        const live = meta.querySelector('[data-char-count-live]');
        if (!announce || !live) return;
        clearTimeout(countAnnouncers.get(area));
        countAnnouncers.set(area, setTimeout(() => {
            const remaining = max - area.value.length;
            if (remaining > max * 0.1) {
                live.textContent = '';
            } else if (remaining > 0) {
                live.textContent = `Il reste ${remaining} caractère${remaining > 1 ? 's' : ''}.`;
            } else {
                live.textContent = `Limite de ${max} caractères atteinte.`;
            }
        }, 1000));
    }

    function initCharCounters(root) {
        root.querySelectorAll('textarea[data-char-count]').forEach((area) => updateCharCount(area));
    }

    initCharCounters(document);

    // ==========================================
    // 5 quater. APERÇU DE LA PHOTO DE PROFIL (avant enregistrement)
    // ==========================================
    // Mêmes règles que le serveur (ProfileFormType) pour prévenir tout de suite ; le serveur reste seul juge.
    const AVATAR_TYPES = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
    const AVATAR_MAX_BYTES = 2 * 1024 * 1024;
    const originalAvatars = new WeakMap();

    document.addEventListener('change', (e) => {
        const fileInput = e.target.closest('[data-avatar-input]');
        if (fileInput) {
            previewAvatar(fileInput);
            return;
        }
        const removeBox = e.target.closest('[data-avatar-remove]');
        if (removeBox) previewAvatarRemoval(removeBox);
    });

    // Remplace la photo affichée (null : remet la photo d'origine)
    function setAvatarPreview(box, element) {
        const current = box.querySelector('.avatar');
        if (!current) return;
        if (!originalAvatars.has(box)) originalAvatars.set(box, current);
        const next = element || originalAvatars.get(box);
        if (next !== current) current.replaceWith(next);
    }

    function setAvatarHint(box, message, isError = false) {
        const hint = box.parentElement.querySelector('[data-avatar-hint]');
        if (!hint) return;
        hint.textContent = message;
        hint.classList.toggle('is-error', isError);
    }

    function previewAvatar(input) {
        const box = input.closest('[data-avatar-box]');
        if (!box) return;
        const file = input.files && input.files[0];
        setAvatarPreview(box, null);

        if (!file) {
            setAvatarHint(box, '');
            return;
        }
        if (!AVATAR_TYPES.includes(file.type)) {
            input.value = '';
            setAvatarHint(box, 'Formats acceptés : JPG, PNG, WEBP ou GIF.', true);
            return;
        }
        if (file.size > AVATAR_MAX_BYTES) {
            input.value = '';
            const size = (file.size / (1024 * 1024)).toFixed(1).replace('.', ',');
            setAvatarHint(box, `Image trop lourde (${size} Mo) : 2 Mo maximum.`, true);
            return;
        }

        // Lecture en data: URL (autorisée par la CSP, contrairement à blob:)
        const reader = new FileReader();
        reader.addEventListener('load', () => {
            const img = new Image();
            img.className = 'avatar avatar--preview';
            img.alt = 'Aperçu de la nouvelle photo';
            img.addEventListener('load', () => {
                if (!input.files || input.files[0] !== file) return; // un autre fichier a été choisi entre-temps
                const maxPixels = Number(input.dataset.maxPixels);
                if (maxPixels && img.naturalWidth * img.naturalHeight > maxPixels) {
                    input.value = '';
                    setAvatarHint(box, `Image trop grande (${img.naturalWidth} × ${img.naturalHeight} pixels) : ${maxPixels / 1e6} mégapixels maximum.`, true);
                    return;
                }
                setAvatarPreview(box, img);
                const removeBox = box.querySelector('[data-avatar-remove]');
                if (removeBox) removeBox.checked = false;
                setAvatarHint(box, 'Aperçu : la nouvelle photo sera enregistrée avec le profil.');
            });
            img.addEventListener('error', () => {
                if (!input.files || input.files[0] !== file) return;
                input.value = '';
                setAvatarHint(box, 'Aperçu impossible : ce fichier ne semble pas être une image valide.', true);
            });
            img.src = reader.result;
        });
        reader.readAsDataURL(file);
    }

    function previewAvatarRemoval(checkbox) {
        const box = checkbox.closest('[data-avatar-box]');
        if (!box) return;
        if (!checkbox.checked) {
            setAvatarPreview(box, null);
            setAvatarHint(box, '');
            return;
        }
        // « Supprimer la photo » l'emporte sur un fichier choisi juste avant
        const input = box.querySelector('[data-avatar-input]');
        if (input) input.value = '';
        const placeholder = document.createElement('div');
        placeholder.className = 'avatar avatar--preview';
        placeholder.textContent = box.dataset.initial || '';
        setAvatarPreview(box, placeholder);
        setAvatarHint(box, 'La photo actuelle sera supprimée à l\'enregistrement.');
    }

    // ==========================================
    // 6. « VOIR TOUT » : bouton affiché seulement si le texte déborde
    // ==========================================
    function initReadMore() {
        document.querySelectorAll('.review-card__more').forEach((btn) => {
            const text = btn.previousElementSibling;
            btn.hidden = !text || text.scrollHeight <= text.clientHeight + 1;
        });
    }

    initReadMore();
    let resizeTimer;
    window.addEventListener('resize', () => {
        clearTimeout(resizeTimer);
        resizeTimer = setTimeout(initReadMore, 150);
    });
    if (document.fonts) document.fonts.ready.then(initReadMore);

    // Grille ↔ liste : seules les critiques sont remplacées ; le serveur retient le choix (cookie)
    // Ajoute la suite du fil sous les critiques déjà affichées, puis remplace le bouton (ou le retire à la fin)
    async function loadMoreReviews(link) {
        if (link.getAttribute('aria-busy') === 'true') return;
        const LIST = '.reviews-grid, .disc-list';
        const view = link.closest('[data-review-view]');
        link.setAttribute('aria-busy', 'true');
        link.classList.add('is-busy');
        link.insertAdjacentHTML('afterbegin', '<span class="spinner" aria-hidden="true"></span>');
        try {
            const response = await fetch(link.href);
            if (!response.ok) throw new Error('Erreur HTTP ' + response.status);
            const next = new DOMParser().parseFromString(await response.text(), 'text/html').querySelector('[data-review-view]');
            if (!view.isConnected) return; // affichage changé (grille / liste) entre-temps
            const list = view.querySelector(LIST);
            const added = next ? [...next.querySelector(LIST).children] : []; // vide : critiques supprimées entre-temps
            if (added.length && added[0].tagName !== list.firstElementChild?.tagName) {
                window.location.assign(link.href); // grille / liste changée dans un autre onglet
                return;
            }
            list.append(...added);
            const nextMore = next?.querySelector('.load-more');
            if (nextMore) link.closest('.load-more').replaceWith(nextMore);
            else link.closest('.load-more').remove();
            initReadMore();
            if (added.length) {
                // Clavier et lecteur d'écran : on reprend à la première critique ajoutée, sans faire défiler la page
                added[0].tabIndex = -1;
                added[0].focus({ preventScroll: true });
            }
        } catch (err) {
            console.error('Suite du fil :', err);
            link.removeAttribute('aria-busy');
            link.classList.remove('is-busy');
            link.querySelector('.spinner')?.remove();
            showToast('Connexion impossible : réessaie dans un instant.', 'error');
        }
    }

    async function switchReviewView(url) {
        const current = document.querySelector('[data-review-view]');
        if (!current || current.getAttribute('aria-busy') === 'true') return;
        current.setAttribute('aria-busy', 'true');
        try {
            const response = await fetch(url);
            if (!response.ok) throw new Error('Erreur HTTP ' + response.status);
            const page = new DOMParser().parseFromString(await response.text(), 'text/html');
            const next = page.querySelector('[data-review-view]');
            if (!next) throw new Error('Critiques absentes de la réponse');
            current.replaceWith(next);
            next.querySelector('[data-view-link][aria-current]')?.focus({ preventScroll: true });
            initReadMore();
        } catch (err) {
            console.error('Changement d\'affichage :', err);
            current.removeAttribute('aria-busy');
            showToast('Connexion impossible : l\'affichage n\'a pas changé.', 'error');
        }
    }

    // ==========================================
    // 6 bis. MISE EN AVANT : critique ou brouillon tout juste publié, modifié ou enregistré
    // ==========================================
    // Le serveur ajoute la classe .is-highlighted (animation CSS) ; on la fait défiler à l'écran si besoin.
    const highlighted = document.querySelector('.is-highlighted');
    if (highlighted) {
        const header = document.querySelector('.site-header');
        const top = header ? header.getBoundingClientRect().bottom : 0;
        const rect = highlighted.getBoundingClientRect();
        if (rect.top < top || rect.bottom > window.innerHeight) {
            highlighted.scrollIntoView({ block: 'center' });
        }
    }

    // ==========================================
    // 6 bis-2. ORDRE DES ALBUMS ÉPINGLÉS (boutons ← → du profil)
    // ==========================================
    // Déplacement immédiat à l'écran ; l'ordre complet est envoyé après une courte pause (plusieurs clics = un envoi).
    // Refus du serveur : retour au dernier ordre enregistré.
    const pinList = document.querySelector('.pin-list');
    const pinModal = document.getElementById('pin-modal');
    let pinSheetCard = null; // carte affichée dans la fiche (mobile)
    const pinCards = () => [...pinList.querySelectorAll('[data-pin-id]')];
    let savedPinOrder = pinList ? pinCards() : [];
    let pinOrderTimer;
    let pinOrderSaving = false;

    function syncPinButtons() {
        const cards = pinCards();
        cards.forEach((card, i) => {
            card.querySelector('[data-pin-move="-1"]').disabled = i === 0;
            card.querySelector('[data-pin-move="1"]').disabled = i === cards.length - 1;
        });
        syncPinSheet();
    }

    // Place de l'album dans la fiche ouverte : « 2 / 4 » et flèches utilisables
    function syncPinSheet() {
        if (!pinModal || !pinSheetCard) return;
        const cards = pinCards();
        const index = cards.indexOf(pinSheetCard);
        pinModal.querySelector('[data-pin-sheet="position"]').textContent = `${index + 1} / ${cards.length}`;
        pinModal.querySelectorAll('[data-pin-move]').forEach((button) => {
            button.disabled = !cards[index + Number(button.dataset.pinMove)];
        });
    }

    // Fiche d'un album épinglé (mobile) : reprend le contenu de la carte touchée
    function openPinSheet(card) {
        pinSheetCard = card;
        const part = (name) => pinModal.querySelector(`[data-pin-sheet="${name}"]`);
        const text = (selector) => card.querySelector(selector)?.textContent.trim() || '';

        part('cover').src = card.querySelector('.cover').src;
        part('title').textContent = card.dataset.title;
        part('artist').textContent = text('.pin-card__artist');
        part('rating').textContent = text('.pin-card__rating strong');
        part('rating').parentElement.hidden = !part('rating').textContent;
        part('note').textContent = text('.pin-card__note');
        part('note').hidden = !part('note').textContent;
        const link = card.querySelector('.pin-card__link');
        part('link').hidden = !link;
        if (link) part('link').href = link.href;
        if (part('edit')) part('edit').dataset.pinAlbum = card.querySelector('[data-pin-album]').dataset.pinAlbum;

        syncPinSheet();
        openModal(pinModal);
    }

    function movePin(button) {
        // Boutons de la carte (ordinateur) ou de la fiche ouverte (mobile)
        const card = button.closest('[data-pin-id]') || pinSheetCard;
        const cards = pinCards();
        const direction = Number(button.dataset.pinMove);
        const neighbour = cards[cards.indexOf(card) + direction];
        if (!neighbour) return;

        if (direction < 0) neighbour.before(card); else neighbour.after(card);
        syncPinButtons();
        // Le déplacement fait perdre le focus ; en bout de liste, il passe au bouton opposé
        const inSheet = pinModal?.contains(button);
        (button.disabled ? (inSheet ? pinModal : card).querySelector(`[data-pin-move="${-direction}"]`) : button).focus({ preventScroll: true });
        if (!inSheet) card.scrollIntoView({ block: 'nearest', inline: 'center' });

        const live = document.querySelector('[data-pin-live]');
        if (live) live.textContent = `${card.dataset.title} : position ${pinCards().indexOf(card) + 1} sur ${cards.length}.`;

        clearTimeout(pinOrderTimer);
        pinOrderTimer = setTimeout(savePinOrder, 500);
    }

    async function savePinOrder(leaving = false) {
        clearTimeout(pinOrderTimer);
        // Un seul envoi à la fois : la suite est envoyée à la fin de l'envoi en cours (sauf si la page se ferme)
        if (pinOrderSaving && !leaving) return;
        const order = pinCards();
        if (!pinOrderSaving && order.every((card, i) => card === savedPinOrder[i])) return;

        pinOrderSaving = true;
        let refusal = null;
        try {
            const body = new FormData();
            order.forEach((card) => body.append('ids[]', card.dataset.pinId));
            const response = await fetch(pinList.dataset.url, {
                method: 'POST',
                headers: { 'X-CSRF-Token': pinList.dataset.token },
                body,
                keepalive: true,
            });
            if (!response.ok) {
                const data = await response.json().catch(() => ({}));
                refusal = data.error || 'Le nouvel ordre n\'a pas pu être enregistré, réessaie.';
            }
        } catch (err) {
            refusal = 'Connexion impossible : le nouvel ordre n\'a pas été enregistré.';
        }
        pinOrderSaving = false;

        if (refusal) {
            pinList.prepend(...savedPinOrder);
            syncPinButtons();
            if (pinModal?.open) closeModal(pinModal); // le message serait caché derrière la fiche
            showToast(refusal, 'error');
            return;
        }
        savedPinOrder = order;
        savePinOrder(); // déplacements faits pendant l'envoi
    }

    // Page quittée juste après un déplacement : l'ordre part tout de suite
    if (pinList?.dataset.url) window.addEventListener('pagehide', () => savePinOrder(true));

    // ==========================================
    // 6 bis-3. EN-TÊTE MOBILE : masqué en descendant, de retour dès qu'on remonte
    // ==========================================
    // La classe n'a d'effet que sous 768px (CSS).
    const siteHeader = document.querySelector('.site-header');
    if (siteHeader) {
        const THRESHOLD = 8; // petits tremblements du doigt ignorés
        // Position bornée à la page : le rebond d'iOS en haut et en bas ne compte pas comme un changement de sens
        const scrollPosition = () => Math.min(
            Math.max(0, window.scrollY),
            Math.max(0, document.documentElement.scrollHeight - window.innerHeight),
        );
        let lastY = scrollPosition();

        window.addEventListener('scroll', () => {
            const y = scrollPosition();
            if (y <= siteHeader.offsetHeight) {
                siteHeader.classList.remove('is-hidden'); // haut de page : toujours visible
            } else if (Math.abs(y - lastY) < THRESHOLD) {
                return;
            } else {
                siteHeader.classList.toggle('is-hidden', y > lastY);
            }
            lastY = y;
        }, { passive: true });
    }

    // ==========================================
    // 6 ter. ANIMATIONS PONCTUELLES (like, note)
    // ==========================================
    // La classe est retirée à la fin de l'animation pour pouvoir la rejouer au prochain clic.
    const ONE_SHOT_ANIMATIONS = ['is-popping', 'is-ticking-up', 'is-ticking-down', 'is-refused', 'is-bumped'];

    document.addEventListener('animationend', (e) => {
        if (e.target.classList) e.target.classList.remove(...ONE_SHOT_ANIMATIONS);
    });

    function replayAnimation(element, className) {
        if (!element) return;
        element.classList.remove(className);
        void element.getBoundingClientRect(); // force le recalcul : l'animation repart même si elle vient d'être jouée
        element.classList.add(className);
    }

    // ==========================================
    // FONCTIONS UTILITAIRES INTERNES
    // ==========================================
    const listenModal = document.getElementById('listen-modal');

    // Spotify : lien direct vers l'album ; autres plateformes : recherche « artiste titre »
    const LISTEN_URLS = {
        spotify: (d) => `https://open.spotify.com/album/${encodeURIComponent(d.spotifyId)}`,
        apple: (d, q) => `https://music.apple.com/fr/search?term=${q}`,
        deezer: (d, q) => `https://www.deezer.com/fr/search/${q}`,
        youtube: (d, q) => `https://music.youtube.com/search?q=${q}`,
        tidal: (d, q) => `https://listen.tidal.com/search?q=${q}`,
        amazon: (d, q) => `https://music.amazon.fr/search/${q}`,
        soundcloud: (d, q) => `https://soundcloud.com/search?q=${q}`,
    };

    function openListenModal(data) {
        const q = encodeURIComponent(`${data.artist} ${data.title}`);
        listenModal.querySelector('.listen-album__title').textContent = data.title;
        listenModal.querySelector('.listen-album__artist').textContent = data.artist;
        listenModal.querySelectorAll('.listen-link').forEach((link) => {
            const build = LISTEN_URLS[link.dataset.platform];
            if (build) link.href = build(data, q);
        });
        openModal(listenModal);
        focusFirst(listenModal.querySelector('.listen-list'));
    }

    // Place le focus sur le premier champ (ou à défaut le premier élément interactif) d'un conteneur
    function focusFirst(container) {
        if (!container) return;
        const target = container.querySelector('.star-picker__half[tabindex="0"], input:not([type="hidden"]), textarea, select')
            || container.querySelector('.review-full__text')
            || container.querySelector('a[href], button:not([disabled]), [tabindex="0"]');
        // Critique entière : le focus ne doit pas faire défiler la modale au-delà de la pochette
        if (target) target.focus({ preventScroll: target.matches('.review-full__text') });
    }

    const VERDICTS = ['', 'À fuir', 'À fuir', 'Bof', 'Bof', 'Correct', 'Correct', 'Solide', 'Solide', 'Indispensable', "Chef-d'œuvre"];

    function setStarRating(field, value) {
        if (!field) return;
        const input = field.querySelector('.rating-input');
        if (input && value) input.value = value;

        field.querySelectorAll('.star-picker .star').forEach((star, i) => {
            star.classList.toggle('is-full', value >= (i + 1) * 2);
            star.classList.toggle('is-half', value === i * 2 + 1);
        });

        const display = field.querySelector('.rating-display__value');
        const verdict = field.querySelector('.rating-display__verdict');
        if (display) display.textContent = value || '–';
        if (verdict) verdict.textContent = VERDICTS[value] || '';

        const errors = field.querySelector('.form-errors');
        if (errors && value) errors.textContent = '';

        // Groupe radio : une seule demi-étoile atteignable au Tab (la note choisie, sinon la première)
        const halves = [...field.querySelectorAll('.star-picker__half')];
        halves.forEach((half) => {
            const checked = Number(half.dataset.value) === value;
            half.setAttribute('aria-checked', String(checked));
            half.tabIndex = checked || (!value && half === halves[0]) ? 0 : -1;
        });
    }

    // Note choisie par l'utilisateur (clic ou clavier) : affichage, petit rebond du chiffre, brouillon local.
    // (setStarRating seul sert aussi à l'initialisation et à la restauration : rien à sauvegarder alors.)
    function pickRating(field, value) {
        if (!field) return;
        setStarRating(field, value);
        replayAnimation(field.querySelector('.rating-display__value'), 'is-bumped');
        const reviewForm = field.closest('.review-form');
        if (reviewForm) saveDraft(reviewForm);
    }

    function initStarFields(root) {
        root.querySelectorAll('.star-field').forEach((field) => {
            const input = field.querySelector('.rating-input');
            setStarRating(field, input ? Number(input.value) || 0 : 0);
        });
    }

    // État d'un bouton like ; animate : le cœur bat (nouveau like) et le compteur défile
    function setLikeState(button, liked, count, animate) {
        const heart = button.querySelector('.heart-icon');
        const countSpan = button.querySelector('.like-count');
        const becomesLiked = liked && !button.classList.contains('is-liked');

        button.classList.toggle('is-liked', liked);
        button.setAttribute('aria-pressed', String(liked));
        if (heart) heart.setAttribute('fill', liked ? 'currentColor' : 'none');

        if (countSpan && countSpan.textContent.trim() !== String(count)) {
            const up = count > Number(countSpan.textContent);
            countSpan.textContent = String(count);
            if (animate) {
                countSpan.classList.remove('is-ticking-up', 'is-ticking-down');
                replayAnimation(countSpan, up ? 'is-ticking-up' : 'is-ticking-down');
            }
        }
        if (animate && becomesLiked) replayAnimation(heart, 'is-popping');
    }
    function openModal(dialogEl) {
        if (!dialogEl) return;
        if (typeof dialogEl.showModal === 'function') {
            dialogEl.showModal();
        } else {
            dialogEl.classList.add('is-open');
        }
    }

    function closeModal(dialogEl) {
        if (!dialogEl) return;
        if (typeof dialogEl.close === 'function') {
            dialogEl.close();
        } else {
            dialogEl.classList.remove('is-open');
        }
    }

    function loadModalContent(url) {
        if (modalBody) modalBody.innerHTML = '<p class="loading-text"><span class="spinner" aria-hidden="true"></span> Chargement…</p>';

        fetch(url)
            .then(async (response) => {
                // 503 : le serveur renvoie un message prêt à afficher (Spotify indisponible)
                if (!response.ok && response.status !== 503) throw new Error('Erreur HTTP ' + response.status);
                return response.text();
            })
            .then(html => {
                if (modalBody) {
                    modalBody.innerHTML = html;
                    initStarFields(modalBody);
                    initCharCounters(modalBody);
                    modalBody.querySelectorAll('.review-form').forEach(restoreDraft);
                    focusFirst(modalBody);
                }
            })
            .catch(err => {
                if (modalBody) modalBody.innerHTML = `<p class="form-alert">Erreur : ${err.message}</p>`;
                console.error('Fetch error:', err);
            });
    }

    // Bouton cliqué : roue + libellé de chargement ; tous les boutons d'envoi sont bloqués pendant l'envoi
    function setFormBusy(form, busy, submitter = null) {
        const buttons = [...form.querySelectorAll('[type="submit"]')];
        const submit = submitter || buttons.find((b) => !b.classList.contains('btn-save-draft')) || buttons[0];
        form.dataset.submitting = busy ? 'true' : '';
        form.setAttribute('aria-busy', String(busy));
        buttons.forEach((b) => { b.disabled = busy; });
        if (!submit) return;
        if (busy) {
            const label = submit.dataset.busyLabel
                || (submit.classList.contains('btn-save-draft') ? 'Enregistrement…' : 'Publication…');
            submit.dataset.label = submit.textContent;
            submit.innerHTML = `<span class="spinner" aria-hidden="true"></span> ${label}`;
        } else if (submit.dataset.label) {
            submit.textContent = submit.dataset.label;
        }
    }

    // Formulaires des pages : roue dans le bouton cliqué jusqu'à l'affichage de la page suivante, sans second envoi
    function markFormBusy(form, submitter = null) {
        const button = submitter || form.querySelector('[type="submit"]');
        form.dataset.submitting = 'true';
        form.setAttribute('aria-busy', 'true');
        if (button && button.tagName === 'BUTTON' && !button.querySelector('.spinner')) {
            button.classList.add('is-busy');
            button.insertAdjacentHTML('afterbegin', '<span class="spinner" aria-hidden="true"></span>');
        }
        // Désactivation au tour suivant : un bouton désactivé tout de suite serait retiré des données envoyées
        setTimeout(() => {
            form.querySelectorAll('[type="submit"]').forEach((b) => { b.disabled = true; });
        }, 0);
    }

    function resetFormBusy(form) {
        delete form.dataset.submitting;
        form.removeAttribute('aria-busy');
        form.querySelectorAll('[type="submit"]').forEach((b) => {
            b.disabled = false;
            b.classList.remove('is-busy');
            b.querySelector(':scope > .spinner')?.remove();
        });
    }

    function showFormAlert(form, message) {
        let alert = form.querySelector('.form-alert');
        if (!alert) {
            alert = document.createElement('p');
            alert.className = 'form-alert';
            alert.setAttribute('role', 'alert');
            form.prepend(alert);
        }
        alert.textContent = message;
    }

    function handleAjaxFormPost(form, submitter = null) {
        // Empêche les envois multiples (double clic / spam du bouton)
        if (form.dataset.submitting === 'true') return;

        // Le nom du bouton cliqué (ex. save_draft) doit faire partie des données envoyées
        const formData = new FormData(form);
        if (submitter && submitter.name) formData.append(submitter.name, submitter.value);
        setFormBusy(form, true, submitter);

        fetch(form.action, {
            method: 'POST',
            body: formData,
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        })
        .then(async (res) => {
            // Formulaire invalide : le serveur renvoie le HTML du formulaire avec ses erreurs
            if (!(res.headers.get('Content-Type') || '').includes('application/json')) {
                if (modalBody) {
                    modalBody.innerHTML = await res.text();
                    initStarFields(modalBody);
                    initCharCounters(modalBody);
                }
                return;
            }
            const data = await res.json();
            if (data.status === 'success') {
                clearDraft(form);
                // On garde le bouton désactivé jusqu'à la redirection
                if (reviewModal) closeModal(reviewModal);
                window.location.href = data.redirect;
                return;
            }
            setFormBusy(form, false, submitter);
            showFormAlert(form, data.message || 'La publication a échoué, réessaie.');
        })
        .catch((err) => {
            console.error('Erreur traitement formulaire AJAX :', err);
            setFormBusy(form, false, submitter);
            showFormAlert(form, 'Connexion impossible, vérifie ton réseau et réessaie.');
        });
    }

});