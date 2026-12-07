// Small helpers shared by the admin pages (ISM-193, ISM-194). Plain JavaScript, no build.
(function () {
    // Dismissible top pop-up flash and error banners.
    document.querySelectorAll('[data-dismiss-toast]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var toast = btn.closest('[data-flash-toast]');
            if (toast) {
                toast.hidden = true;
            }
        });
    });

    // Live search: <input type="search" data-filter="#rows"> hides the rows of #rows whose
    // data-search text does not contain every word typed. Paired expandable detail rows follow
    // their parent row so an open editor never appears beneath another row. Submitting the form
    // searches on the server too, and row forms carry the active search query.
    document.querySelectorAll('input[data-filter]').forEach(function (field) {
        var rows = document.querySelector(field.dataset.filter);
        if (!rows) {
            return;
        }
        var syncSearchInputs = function () {
            document.querySelectorAll('input[data-sync-search]').forEach(function (hidden) {
                hidden.value = field.value;
            });
        };
        var apply = function () {
            var words = field.value.toLowerCase().split(/\s+/).filter(Boolean);
            var visibleCount = 0;
            rows.querySelectorAll('[data-search]').forEach(function (row) {
                var text = row.dataset.search.toLowerCase();
                var match = words.every(function (word) { return text.indexOf(word) !== -1; });
                row.hidden = !match;
                if (match) {
                    visibleCount++;
                }
                var mapId = row.getAttribute('data-map-row');
                if (mapId) {
                    var detail = document.getElementById('map-editor-' + mapId);
                    var toggle = row.querySelector('[data-map-edit-toggle]');
                    if (detail) {
                        var expanded = toggle && toggle.getAttribute('aria-expanded') === 'true';
                        detail.hidden = !match || !expanded;
                    }
                }
                var keyId = row.getAttribute('data-key-row');
                if (keyId) {
                    var keyDetail = rows.querySelector('[data-key-detail="' + keyId + '"]');
                    if (keyDetail) {
                        keyDetail.hidden = !match;
                    }
                    var keyEditor = document.getElementById('key-editor-' + keyId);
                    var keyToggle = row.querySelector('[data-key-edit-toggle]');
                    if (keyEditor) {
                        var keyExpanded = keyToggle && keyToggle.getAttribute('aria-expanded') === 'true';
                        keyEditor.hidden = !match || !keyExpanded;
                    }
                }
            });
            var emptyNote = rows.querySelector('[data-filter-empty]');
            if (emptyNote) {
                emptyNote.hidden = visibleCount > 0 || words.length === 0;
            }
            syncSearchInputs();
        };
        field.addEventListener('input', apply);
        apply();
    });

    // Expandable row editor on the Imported maps table.
    var mapToggles = document.querySelectorAll('[data-map-edit-toggle]');
    if (mapToggles.length > 0) {
        var getParts = function (mapId) {
            var summaryRow = document.querySelector('tr[data-map-row="' + mapId + '"]');
            var detailRow = document.getElementById('map-editor-' + mapId);
            var toggle = summaryRow ? summaryRow.querySelector('[data-map-edit-toggle]') : null;
            var form = detailRow ? detailRow.querySelector('[data-map-settings-form]') : null;
            return { summaryRow: summaryRow, detailRow: detailRow, toggle: toggle, form: form };
        };

        var restoreForm = function (form) {
            if (!form) {
                return;
            }
            form.querySelectorAll('[data-saved-value]').forEach(function (input) {
                input.value = input.getAttribute('data-saved-value') || '';
                input.removeAttribute('aria-invalid');
                var describedBy = input.getAttribute('aria-describedby');
                if (describedBy) {
                    var kept = describedBy.split(/\s+/).filter(function (id) {
                        return id && id.indexOf('-error-') === -1;
                    });
                    if (kept.length > 0) {
                        input.setAttribute('aria-describedby', kept.join(' '));
                    } else {
                        input.removeAttribute('aria-describedby');
                    }
                }
            });
            form.querySelectorAll('.map-field.has-error').forEach(function (field) {
                field.classList.remove('has-error');
            });
            form.querySelectorAll('.field-error').forEach(function (err) {
                err.remove();
            });
        };

        var collapseRow = function (mapId, options) {
            var parts = getParts(mapId);
            if (!parts.summaryRow || !parts.detailRow || !parts.toggle) {
                return;
            }
            if (options && options.restore) {
                restoreForm(parts.form);
            }
            parts.detailRow.hidden = true;
            parts.summaryRow.classList.remove('is-expanded');
            parts.toggle.setAttribute('aria-expanded', 'false');
            parts.toggle.classList.remove('active');
            if (options && options.returnFocus) {
                parts.toggle.focus();
            }
        };

        var focusPanel = function (detailRow, preferInvalid) {
            if (!detailRow || detailRow.hidden) {
                return;
            }
            var target = preferInvalid ? detailRow.querySelector('[aria-invalid="true"]') : null;
            if (!target) {
                target = detailRow.querySelector('input:not([type=hidden]), select, textarea, button, a[href]');
            }
            if (target) {
                target.focus();
            }
        };

        var expandRow = function (mapId, options) {
            mapToggles.forEach(function (other) {
                var otherId = other.getAttribute('data-map-edit-toggle');
                if (otherId && otherId !== mapId && other.getAttribute('aria-expanded') === 'true') {
                    collapseRow(otherId, { restore: false, returnFocus: false });
                }
            });
            var parts = getParts(mapId);
            if (!parts.summaryRow || !parts.detailRow || !parts.toggle) {
                return;
            }
            parts.summaryRow.classList.add('is-expanded');
            parts.toggle.setAttribute('aria-expanded', 'true');
            parts.toggle.classList.add('active');
            parts.detailRow.hidden = parts.summaryRow.hidden;
            focusPanel(parts.detailRow, Boolean(options && options.preferInvalid));
        };

        mapToggles.forEach(function (toggle) {
            toggle.addEventListener('click', function () {
                var mapId = toggle.getAttribute('data-map-edit-toggle');
                if (!mapId) {
                    return;
                }
                if (toggle.getAttribute('aria-expanded') === 'true') {
                    collapseRow(mapId, { restore: false, returnFocus: false });
                } else {
                    expandRow(mapId, { preferInvalid: false });
                }
            });
        });

        document.querySelectorAll('[data-map-edit-cancel]').forEach(function (cancelBtn) {
            cancelBtn.addEventListener('click', function () {
                var mapId = cancelBtn.getAttribute('data-map-edit-cancel');
                if (mapId) {
                    collapseRow(mapId, { restore: true, returnFocus: true });
                }
            });
        });

        // After a failed validation save, move focus to the first invalid field inside the reopened panel.
        var openPanel = document.querySelector('tr.map-editor-row:not([hidden])');
        if (openPanel) {
            focusPanel(openPanel, true);
        }
    }

    // Mall ID requirement badge helper shared by Create a key and each row's inline editor.
    // Updates the badge and required attribute when sync abilities toggle, without EVER clearing mall_id.
    var syncMallRequirementForForm = function (form) {
        if (!form) {
            return;
        }
        var mallIdInput = form.querySelector('[data-mall-id-input]') || form.querySelector('#create-key-mall-id');
        var mallIdBadge = form.querySelector('[data-mall-id-badge]');
        var abilityBoxes = form.querySelectorAll('input[data-ability-box], input[data-create-ability]');
        if (!mallIdInput || !mallIdBadge) {
            return;
        }
        var seen = {};
        var needed = [];
        abilityBoxes.forEach(function (box) {
            if (seen[box.value]) {
                return;
            }
            seen[box.value] = true;
            if (box.checked && box.getAttribute('data-requires-mall-id') === 'true') {
                needed.push(box.value);
            }
        });
        if (needed.length > 0) {
            mallIdInput.required = true;
            mallIdInput.setAttribute('aria-required', 'true');
            mallIdBadge.textContent = 'Required for ' + needed.join(', ');
            mallIdBadge.classList.remove('off');
            mallIdBadge.classList.add('warn');
        } else {
            mallIdInput.required = false;
            mallIdInput.removeAttribute('aria-required');
            mallIdBadge.textContent = 'Optional for selected permissions';
            mallIdBadge.classList.remove('warn');
            mallIdBadge.classList.add('off');
        }
    };

    document.querySelectorAll('[data-mall-id-scope], #create-key').forEach(function (form) {
        if (form.dataset.mallScopeBound === '1') {
            return;
        }
        form.dataset.mallScopeBound = '1';
        form.querySelectorAll('input[data-ability-box], input[data-create-ability]').forEach(function (box) {
            box.addEventListener('change', function () {
                syncMallRequirementForForm(form);
            });
        });
        syncMallRequirementForForm(form);
    });

    // Expandable inline row editor on the API keys table.
    var keyToggles = document.querySelectorAll('[data-key-edit-toggle]');
    if (keyToggles.length > 0) {
        var getKeyParts = function (keyId) {
            var summaryRow = document.querySelector('tr[data-key-row="' + keyId + '"]');
            var editorRow = document.getElementById('key-editor-' + keyId);
            var toggle = summaryRow ? summaryRow.querySelector('[data-key-edit-toggle]') : null;
            var form = editorRow ? editorRow.querySelector('[data-key-settings-form]') : null;
            return { summaryRow: summaryRow, editorRow: editorRow, toggle: toggle, form: form };
        };

        var restoreKeyForm = function (form) {
            if (!form) {
                return;
            }
            form.querySelectorAll('[data-saved-value]').forEach(function (input) {
                input.value = input.getAttribute('data-saved-value') || '';
                input.removeAttribute('aria-invalid');
                var describedBy = input.getAttribute('aria-describedby');
                if (describedBy) {
                    var kept = describedBy.split(/\s+/).filter(function (id) {
                        return id && id.indexOf('-error-') === -1;
                    });
                    if (kept.length > 0) {
                        input.setAttribute('aria-describedby', kept.join(' '));
                    } else {
                        input.removeAttribute('aria-describedby');
                    }
                }
            });
            form.querySelectorAll('[data-saved-checked]').forEach(function (input) {
                input.checked = input.getAttribute('data-saved-checked') === 'true';
            });
            form.querySelectorAll('[data-reset-on-cancel]').forEach(function (search) {
                search.value = '';
                search.dispatchEvent(new Event('input', { bubbles: true }));
            });
            form.querySelectorAll('.has-error').forEach(function (container) {
                container.classList.remove('has-error');
            });
            form.querySelectorAll('.ak-error').forEach(function (err) {
                err.remove();
            });
            syncMallRequirementForForm(form);
        };

        var collapseKeyRow = function (keyId, options) {
            var parts = getKeyParts(keyId);
            if (!parts.summaryRow || !parts.editorRow || !parts.toggle) {
                return;
            }
            if (options && options.restore) {
                restoreKeyForm(parts.form);
            }
            parts.editorRow.hidden = true;
            parts.summaryRow.classList.remove('is-expanded');
            parts.toggle.setAttribute('aria-expanded', 'false');
            parts.toggle.classList.remove('active');
            if (options && options.returnFocus) {
                parts.toggle.focus();
            }
        };

        var focusKeyPanel = function (editorRow, preferInvalid) {
            if (!editorRow || editorRow.hidden) {
                return;
            }
            var target = preferInvalid ? editorRow.querySelector('[aria-invalid="true"]') : null;
            if (!target) {
                target = editorRow.querySelector('input:not([type=hidden]), select, textarea, button');
            }
            if (target) {
                target.focus();
            }
        };

        var expandKeyRow = function (keyId, options) {
            keyToggles.forEach(function (other) {
                var otherId = other.getAttribute('data-key-edit-toggle');
                if (otherId && otherId !== keyId && other.getAttribute('aria-expanded') === 'true') {
                    collapseKeyRow(otherId, { restore: false, returnFocus: false });
                }
            });
            var parts = getKeyParts(keyId);
            if (!parts.summaryRow || !parts.editorRow || !parts.toggle) {
                return;
            }
            parts.summaryRow.classList.add('is-expanded');
            parts.toggle.setAttribute('aria-expanded', 'true');
            parts.toggle.classList.add('active');
            parts.editorRow.hidden = parts.summaryRow.hidden;
            focusKeyPanel(parts.editorRow, Boolean(options && options.preferInvalid));
        };

        keyToggles.forEach(function (toggle) {
            toggle.addEventListener('click', function () {
                var keyId = toggle.getAttribute('data-key-edit-toggle');
                if (!keyId) {
                    return;
                }
                if (toggle.getAttribute('aria-expanded') === 'true') {
                    collapseKeyRow(keyId, { restore: false, returnFocus: false });
                } else {
                    expandKeyRow(keyId, { preferInvalid: false });
                }
            });
        });

        document.querySelectorAll('[data-key-edit-cancel]').forEach(function (cancelBtn) {
            cancelBtn.addEventListener('click', function () {
                var keyId = cancelBtn.getAttribute('data-key-edit-cancel');
                if (keyId) {
                    collapseKeyRow(keyId, { restore: true, returnFocus: true });
                }
            });
        });

        // Legacy "all maps" scope toggle inside key row editors: checking any map switches scope to "selected";
        // switching back to "all" clears map checkboxes so legacy all-maps access is preserved.
        document.querySelectorAll('[data-key-settings-form]').forEach(function (form) {
            var scopeGroup = form.querySelector('[data-map-scope-group]');
            if (!scopeGroup) {
                return;
            }
            var allRadio = scopeGroup.querySelector('input[value="all"]');
            var selectedRadio = scopeGroup.querySelector('input[value="selected"]');
            var mapBoxes = form.querySelectorAll('input[data-map-checkbox]');
            mapBoxes.forEach(function (box) {
                box.addEventListener('change', function () {
                    if (box.checked && selectedRadio) {
                        selectedRadio.checked = true;
                    }
                });
            });
            if (allRadio) {
                allRadio.addEventListener('change', function () {
                    if (allRadio.checked) {
                        mapBoxes.forEach(function (box) { box.checked = false; });
                    }
                });
            }
        });

        var openKeyPanel = document.querySelector('tr.ak-editor-row:not([hidden])');
        if (openKeyPanel) {
            focusKeyPanel(openKeyPanel, true);
        }
    }

    // Click to edit: a button.edit-name[data-edit="#form"] hides itself (or its data-hide container) and shows the form, focused.
    document.querySelectorAll('button.edit-name[data-edit]').forEach(function (button) {
        var form = document.querySelector(button.dataset.edit);
        if (!form) {
            return;
        }
        var hideTarget = button.dataset.hide ? document.querySelector(button.dataset.hide) : button;
        var cancel = form.querySelector('[data-cancel]');
        button.addEventListener('click', function () {
            if (hideTarget) {
                hideTarget.hidden = true;
            }
            form.hidden = false;
            var input = form.querySelector('input:not([type=hidden])');
            if (input) {
                input.focus();
                input.select();
            }
        });
        if (cancel) {
            cancel.addEventListener('click', function () {
                form.hidden = true;
                if (hideTarget) {
                    hideTarget.hidden = false;
                }
                button.focus();
            });
        }
    });

    // Click or keyboard-activate to copy: [data-copy] copies the exact data-copy value, and
    // [data-copy-url] fetches the secret on demand from an authenticated POST endpoint so raw
    // API keys are never embedded in rendered table HTML.
    // Announces success only after copying succeeds; on failure leaves value selectable and shows
    // "Select and copy manually" (or data-copy-fail). Never opens an editor or submits a form.
    document.querySelectorAll('[data-copy], [data-copy-url]').forEach(function (element) {
        var triggerCopy = function (event) {
            if (event) {
                event.stopPropagation();
            }
            var statusSelector = element.getAttribute('data-copy-status');
            var statusEl = statusSelector ? document.querySelector(statusSelector) : null;
            var targetSelector = element.getAttribute('data-copy-target');
            var targetEl = targetSelector ? document.querySelector(targetSelector) : element;
            var labelEl = element.querySelector('[data-copy-label]');
            var defaultLabel = labelEl ? (labelEl.getAttribute('data-default-label') || labelEl.textContent) : null;
            if (labelEl && !labelEl.getAttribute('data-default-label')) {
                labelEl.setAttribute('data-default-label', defaultLabel);
            }

            var announce = function (ok, customFailMessage) {
                if (ok) {
                    var note = element.getAttribute('data-copied') || 'Copied';
                    element.classList.add('copied');
                    if (targetEl && targetEl !== element) {
                        targetEl.classList.add('copied');
                    }
                    if (statusEl) {
                        statusEl.textContent = note;
                        statusEl.classList.remove('is-fail');
                        statusEl.classList.add('is-ok');
                    }
                    if (labelEl) {
                        labelEl.textContent = 'Copied';
                    }
                    setTimeout(function () {
                        element.classList.remove('copied');
                        if (targetEl && targetEl !== element) {
                            targetEl.classList.remove('copied');
                        }
                        if (labelEl && defaultLabel) {
                            labelEl.textContent = defaultLabel;
                        }
                    }, 1800);
                } else {
                    element.classList.remove('copied');
                    if (targetEl && targetEl !== element) {
                        targetEl.classList.remove('copied');
                    }
                    var failNote = customFailMessage || element.getAttribute('data-copy-fail') || 'Select and copy manually';
                    if (statusEl) {
                        statusEl.textContent = failNote;
                        statusEl.classList.remove('is-ok');
                        statusEl.classList.add('is-fail');
                    }
                    if (!element.getAttribute('data-copy-url') && targetEl && window.getSelection && document.createRange) {
                        try {
                            var range = document.createRange();
                            range.selectNodeContents(targetEl);
                            var sel = window.getSelection();
                            sel.removeAllRanges();
                            sel.addRange(range);
                        } catch (error) { /* manual selection still available */ }
                    }
                }
            };

            var writeText = function (text) {
                if (navigator.clipboard && typeof navigator.clipboard.writeText === 'function' && window.isSecureContext !== false) {
                    navigator.clipboard.writeText(text).then(function () { announce(true); }, function () { announce(fallback(text)); });
                } else {
                    announce(fallback(text));
                }
            };

            var copyUrl = element.getAttribute('data-copy-url');
            if (copyUrl) {
                var csrfMeta = document.querySelector('meta[name="csrf-token"]');
                var csrfToken = csrfMeta ? csrfMeta.getAttribute('content') : '';
                fetch(copyUrl, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': csrfToken || ''
                    }
                }).then(function (response) {
                    return response.json().catch(function () { return {}; }).then(function (data) {
                        if (response.ok && data && typeof data.key === 'string' && data.key !== '') {
                            writeText(data.key);
                        } else {
                            announce(false, data && data.message ? data.message : null);
                        }
                    });
                }).catch(function () {
                    announce(false);
                });
                return;
            }

            var text = element.getAttribute('data-copy');
            if (text === null || text === '') {
                text = element.textContent.trim();
            }
            writeText(text);
        };

        element.addEventListener('click', triggerCopy);
        if (element.tagName !== 'BUTTON' && element.tagName !== 'A') {
            element.addEventListener('keydown', function (event) {
                if (event.key === 'Enter' || event.key === ' ') {
                    event.preventDefault();
                    triggerCopy(event);
                }
            });
        }
    });

    function fallback(text) {
        var area = document.createElement('textarea');
        area.value = text;
        area.setAttribute('readonly', '');
        area.style.position = 'fixed';
        area.style.opacity = '0';
        document.body.appendChild(area);
        area.select();
        var copied = false;
        try { copied = Boolean(document.execCommand('copy')); } catch (error) { copied = false; }
        area.remove();
        return copied;
    }

    // Forms that ask before they are sent: <form data-confirm="Question?">.
    document.querySelectorAll('form[data-confirm]').forEach(function (form) {
        form.addEventListener('submit', function (event) {
            if (!window.confirm(form.dataset.confirm)) {
                event.preventDefault();
            }
        });
    });

    // Bring an inline row confirmation (such as a re-issued API key message) into view.
    var scrollTarget = document.querySelector('[data-scroll-into-view]');
    if (scrollTarget && typeof scrollTarget.scrollIntoView === 'function') {
        scrollTarget.scrollIntoView({ block: 'center' });
    }
})();
