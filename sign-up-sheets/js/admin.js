'use strict';

(function ($) {

    // Maybe row key has updated, get that value
    function dlsmb_sus_get_last_css_id(){
        var allIDs = [];
        var last_id = '';
        $('.dlsmb-field-key-repeater-dlssus_tasks tbody TR').each(function () {
            var itemID = $(this).attr('id').split('-');
            allIDs.push(itemID[itemID.length - 1]);
        });
        var IDs = allIDs.filter(function(el) {
            return el.length && el==+el;
        });
        last_id = Math.max.apply(Math, IDs);
        return last_id;
    }

    // Get most recent row id
    var row_key = dlsmb_sus_get_last_css_id();

    // Export Dropdown Toggle
    $(document).on('click', '.fdsus-export-dropdown .fdsus-dropdown-toggle', function(e) {
        e.preventDefault();
        e.stopPropagation();

        var $toggle = $(this);
        var $dropdown = $toggle.closest('.fdsus-export-dropdown');
        var $menu = $dropdown.find('.fdsus-dropdown-menu');
        var isExpanded = $toggle.attr('aria-expanded') === 'true';

        // Close all other dropdowns
        $('.fdsus-export-dropdown .fdsus-dropdown-menu').hide();
        $('.fdsus-export-dropdown .fdsus-dropdown-toggle').attr('aria-expanded', 'false');

        if (!isExpanded) {
            $menu.show();
            $toggle.attr('aria-expanded', 'true');
        }
    });

    // Close dropdown when clicking menu items
    $(document).on('click', '.fdsus-export-dropdown .fdsus-dropdown-menu [role="menuitem"]', function(e) {
        $('.fdsus-export-dropdown .fdsus-dropdown-menu').hide();
        $('.fdsus-export-dropdown .fdsus-dropdown-toggle').attr('aria-expanded', 'false');
    });

    // Close dropdown when clicking outside
    $(document).on('click', function(e) {
        if (!$(e.target).closest('.fdsus-export-dropdown').length) {
            $('.fdsus-export-dropdown .fdsus-dropdown-menu').hide();
            $('.fdsus-export-dropdown .fdsus-dropdown-toggle').attr('aria-expanded', 'false');
        }
    });

    // Close dropdown when pressing ESC
    $(document).on('keydown', function(e) {
        if (e.key === 'Escape') {
            $('.fdsus-export-dropdown .fdsus-dropdown-menu').hide();
            $('.fdsus-export-dropdown .fdsus-dropdown-toggle').attr('aria-expanded', 'false');
        }
    });

    function fdsusShowHideTaskDates() {
        if ($('#dlsmb-field-checkbox--0-dlssus_use_task_dates').prop('checked')) {
            $('.dlsmb-field-key-datepicker-dlssus_date').hide();
            $('.dlsmb-field-key-repeater-dlssus_tasks .dlsmb-repeater-cell-dlssus_tasks-date').show();
            $('#sheet_date').val('');
        } else {
            $('.tasks .dls-sus-task-date INPUT').val('');
            $('.dlsmb-field-key-datepicker-dlssus_date').show();
            $('.dlsmb-field-key-repeater-dlssus_tasks .dlsmb-repeater-cell-dlssus_tasks-date').hide();
        }
    }

    $(document).ready(function () {

        // Task dates
        fdsusShowHideTaskDates();
        $('#dlsmb-field-checkbox--0-dlssus_use_task_dates').change(function () {
            fdsusShowHideTaskDates();
        });
        $('.dlsmb-field-type-repeater').on('dlsmb:add-after', '.dlsmb-js-add', function (event, element) {
            fdsusShowHideTaskDates();
        });

        // Sortable tasks
        $('.tasks').sortable({
            distance: 5,
            opacity: 0.6,
            cursor: 'move'
        });

        // Expand/Collapse all postboxes
        $('.dls-sus-expand-all-postbox').click(function () {
            if ($('.dls-sus-settings .postbox').hasClass('closed')) {
                $('.dls-sus-settings .postbox').removeClass('closed');
                dls_sus_toggle_postboxes();
            } else {
                $('.dls-sus-settings .postbox').addClass('closed');
                dls_sus_toggle_postboxes();
            }
            return false;
        });

        $('.dls-sus-settings .hndle').click(function () {
            dls_sus_toggle_postboxes();
        });

        function dls_sus_toggle_postboxes() {
            if ($('.dls-sus-settings .postbox').hasClass('closed')) {
                $('.dls-sus-expand-all-postbox').text('+ Expand All');
            } else {
                $('.dls-sus-expand-all-postbox').text('- Collapse All');
            }
        }

        // Migrate status
        if ($('.dlssus-migrate-status').length != 0) {
            dlssusCheckMigrateStatus(); // This will run on page load
            var dlssusMigrateCheck = setInterval(function () {
                dlssusCheckMigrateStatus(); // this will run after every X seconds
            }, 5 * 1000);
        }

        function dlssusCheckMigrateStatus() {
            const data = {
                action: 'dlssus_migrate_status',
                '_fdsus-migrate-nonce': (typeof fdsusAdminMigrate !== 'undefined') ? fdsusAdminMigrate.nonce : ''
            };
            $.post(ajaxurl, data, function (response) {
                $('.dlssus-migrate-status').html(response.output);
                if (response.status == 'complete') {
                    clearInterval(dlssusMigrateCheck);
                }
            });
        }

        // Copy Task
        $('body').on('click', '.dlsmb-js-copy', function (e) {
            e.preventDefault();
            row_key = dlsmb_sus_get_last_css_id();
            let new_row_template = $(this).parent('TD').parent('TR').parent('TBODY').children('.dlsmb-blank-repeater')[0].outerHTML;
            // Update row_keys
            row_key++;
            let new_element = $(this).closest('TR').after(new_row_template).next('TR');
            new_element.removeClass('dlsmb-blank-repeater');
            new_element.attr('id', new_element.attr('class').split(' ')[0] + '-' + row_key); // Row ID

            new_element.find('.dlsmb-field .dlsmb-field-element').each(function () {
                dlssus_update_element_id_and_label($(this));
            });

            $(this).closest('TR').find('.dlsmb-js-copy').trigger('dlsmb:copy-after');

            copy_task_row($(this).closest("TR"), new_element, true);
            fdsusShowHideTaskDates();

            return false;
        });

        function dlssus_update_element_id_and_label(element) {
            var new_element_name = element.attr('name');
            var new_element_name_prefix = new_element_name.substr(0, new_element_name.indexOf('[') + 1);
            var new_element_name_suffix = new_element_name.substr(new_element_name.indexOf(']'));
            element.attr('name', new_element_name_prefix + row_key + new_element_name_suffix);
            // Element ID & label
            var new_element_id = element.attr('id');
            if (new_element_id) {
                if (!(element.is('input') && (element.attr('type') === 'checkbox' || element.attr('type') === 'radio'))) {
                    // Non-checkbox and radio elements
                    var new_element_id_split = new_element_id.split('-');
                    var new_element_id_hyphenated_key = '-' + new_element_id_split[new_element_id_split.length - 2] + '-';
                    var new_element_id_prefix = new_element_id.substr(0, new_element_id.indexOf(new_element_id_hyphenated_key));
                    var new_element_id_suffix = new_element_id.substr(new_element_id.indexOf(new_element_id_hyphenated_key) + new_element_id_hyphenated_key.length);
                    element.attr('id', new_element_id_prefix + '-' + row_key + '-' + new_element_id_suffix);
                    element.closest('.dlsmb-field').children('.dlsmb-main-label').attr('for', new_element_id_prefix + '-' + row_key + '-' + new_element_id_suffix);
                } else {
                    // Checkboxes and Radio sub-elements
                    let oldSubElementId = element.attr('id');
                    let newSubElementId = element.attr('id').toLowerCase().replace('dlssus_tasks-x', 'dlssus_tasks-' + row_key);
                    element.attr('id', newSubElementId);
                    element.parent().find('label[for=' + oldSubElementId + ']').each(function () {
                        $(this).attr('for', newSubElementId);
                    });
                }
            }
        }

        function copy_task_row(original_tr, new_tr, copy_data) {
            copy_data = typeof copy_data !== 'undefined' ? copy_data : false;

            let original_element_name;
            let original_row_id;
            original_tr.find('.dlsmb-field :input').each(function () {
                original_element_name = $(this).attr('name');
                let idIndexStart = original_element_name.indexOf('[') + 1;
                let idIndexEnd = original_element_name.indexOf(']') - 1;
                let idLength = idIndexEnd - idIndexStart + 1;
                original_row_id = original_element_name.substr(idIndexStart, idLength);
            });

            new_tr.attr('id', new_tr.attr('class') + '-' + row_key);

            new_tr.find('.dlsmb-field :input').each(function () {
                // Element name
                let new_element = this;
                var new_element_name = $(this).attr('name');
                var new_element_name_prefix = new_element_name.substr(0, new_element_name.indexOf('[') + 1);
                var new_element_name_suffix = new_element_name.substr(new_element_name.indexOf(']'));
                var current_row = new_element_name.substr(new_element_name.indexOf('[') + 1, 1);

                var new_name = new_element_name_prefix + row_key + new_element_name_suffix;
                var original_name = new_element_name_prefix + original_row_id + new_element_name_suffix;
                $(this).attr('name', new_name);

                if (copy_data) {
                    if ($(this).attr('type') == 'text') {
                        $(this).val($(original_tr).find("input[name*='" + original_name + "']").val());
                    } else if ($(this).attr('type') == 'radio') {
                        $(this).val() == $(original_tr).find("input[name*='" + original_name + "']:checked").val() ? this.checked = true : '';
                    } else if ($(this).attr('type') == 'checkbox') {
                        $(original_tr).find("input[name*='" + original_name + "']").each(function () {
                            if (this.checked) {
                                $(new_element).parent().find("input[value='" + $(this).val() + "']").attr('checked', true);
                            }
                        });
                    } else if ($(this).is('select')) {
                        $(original_tr).find("select[name*='" + original_name + "']").find("option").each(function () {
                            if ($(this).attr('selected')) {
                                $(new_element).find("option[value='" + $(this).val() + "']").attr('selected', true);
                            }
                        });
                    } else if ($(this).is('textarea')) {
                        $(this).val($(original_tr).find("textarea[name*='" + original_name + "']").val());
                    }
                }
            });
        }

        $('body').on('click', '.dlsmb-js-add-header', function() {

            // Update row_keys
            row_key = dlsmb_sus_get_last_css_id();
            row_key++;

            //todo:  This needs to be put into a template just like the task row.
            // If you change this, you also need to change EditSheet::repeaterRowOutput() in controller/admin/edit-sheet.php.
            const titleId = 'dlsmb-field-text-dlssus_tasks-' + row_key + '-title';
            var header_row_template = '<tr class="dlsmb-repeater-dlssus_tasks-row dls-sus-task-header-row" id="dlsmb-repeater-dlssus_tasks-row-' + row_key + '"><td class="dlsmb-sort"></td><td colspan="99">' +
                '<label for="' + titleId + '" class="dlsmb-main-label"></label>' +
                '<input name="dlssus_tasks[' + row_key + '][title]" id="' + titleId + '" value="" type="text">' +
                '<input name="dlssus_tasks[' + row_key + '][task_row_type]" value="header" type="hidden">' +
                '<input name="dlssus_tasks[' + row_key + '][id]" value="" type="hidden">' +
                '<a href="#" class="dlsmb-icon dlsmb-js-remove" title="Delete Row"><i class="dashicons dashicons-trash"></i></a>' +
                '</td></tr>';

            const headerRow = $(header_row_template);
            headerRow.find('.dlsmb-main-label').text(wp.i18n.__('Header', 'sign-up-sheets'));
            $(this).parent().parent().after(headerRow);

            fdsusShowHideTaskDates();
            return false;
        });

    });

    $('#select-all-clear').click(function () {
        $('input:checkbox').not(this).prop('checked', this.checked);
    });

})(jQuery);

class ToggleTip {
    constructor(domNode) {
        this.rootEl = domNode;
        this.buttonEl = this.rootEl.querySelector('button[aria-expanded], a[aria-expanded]');

        const controlsId = this.buttonEl.getAttribute('aria-controls');
        this.contentEl = document.getElementById(controlsId);

        this.open = this.buttonEl.getAttribute('aria-expanded') === 'true';

        this.buttonEl.addEventListener('click', this.onButtonClick.bind(this));

        const self = this;

        document.addEventListener('keydown', (event) => {
            const isNotCombinedKey = !(event.ctrlKey || event.altKey || event.shiftKey);
            if (event.key === 'Escape' && isNotCombinedKey) {
                self.close();
            }
        });
    }

    onButtonClick(event) {
        this.toggle(!this.open);
        event.preventDefault();
    }

    toggle(open) {
        // don't do anything if the open state doesn't change
        if (open === this.open) {
            return;
        }

        // update the internal state
        this.open = open;

        // handle DOM updates
        this.buttonEl.setAttribute('aria-expanded', `${open}`);
        if (open) {
            this.contentEl.removeAttribute('hidden');
        } else {
            this.contentEl.setAttribute('hidden', '');
        }
    }

    // Add public open and close methods for convenience
    open() {
        this.toggle(true);
    }

    close() {
        this.toggle(false);
    }
}

// init ToggleTips
const toggleTips = document.querySelectorAll('.fdsus-toggletip');
toggleTips.forEach((toggleTipEl) => {
    new ToggleTip(toggleTipEl);
});

// ---- Modern Settings Page ----
(function () {
    if (!document.querySelector('.fdsus-settings')) return;

    // Conditional fields: show_when
    const condConditionCache = new WeakMap();
    document.querySelectorAll('.fdsus-settings-field[data-show-when]').forEach(function (field) {
        condConditionCache.set(field, JSON.parse(field.dataset.showWhen));
    });

    function fdsusEvalConditions() {
        const condFields = document.querySelectorAll('.fdsus-settings-field[data-show-when]');
        condFields.forEach(function (field) {
            const conditions = condConditionCache.get(field);
            const show = Object.keys(conditions).every(function (depName) {
                const input = document.getElementById(depName) || document.querySelector('[name="' + depName + '"]');
                if (!input) return true;
                const current = input.type === 'checkbox' ? (input.checked ? 'true' : '') : input.value;
                return current === conditions[depName];
            });
            field.classList.toggle('fdsus-settings-field--cond-hidden', !show);
            if (show) field.removeAttribute('hidden');
        });
    }

    fdsusEvalConditions();
    document.addEventListener('change', function (e) {
        if (e.target.closest('.fdsus-settings-form')) fdsusEvalConditions();
    });

    // Search: filter fields and sections
    const search = document.getElementById('fdsus-settings-search');
    if (search) {
        let statusTimer;
        search.addEventListener('input', function () {
            const q = this.value.toLowerCase().trim();
            let visibleSections = 0;

            document.querySelectorAll('.fdsus-settings-section').forEach(function (section) {
                let anyVisible = false;
                const sectionTitle = (section.querySelector('.fdsus-settings-section-title')?.textContent || '').toLowerCase();
                const sectionMatch = !q || sectionTitle.includes(q);

                section.querySelectorAll('.fdsus-settings-field').forEach(function (field) {
                    // Skip fields hidden by show_when conditions — not visible regardless of search
                    if (field.hasAttribute('hidden') || field.classList.contains('fdsus-settings-field--cond-hidden')) {
                        return;
                    }
                    const text = field.dataset.searchable || field.dataset.label || '';
                    const match = !q || sectionMatch || text.includes(q);
                    field.classList.toggle('fdsus-settings-field--hidden', !match);
                    if (match) anyVisible = true;
                });

                const hide = !!q && !anyVisible;
                section.classList.toggle('fdsus-settings-section--hidden', hide);
                if (!hide) visibleSections++;

                document.querySelectorAll('.fdsus-settings-nav-item').forEach(function (navItem) {
                    const link = navItem.querySelector('a');
                    if (link && link.getAttribute('href') === '#' + section.id) {
                        navItem.classList.toggle('fdsus-settings-nav-item--hidden', hide);
                    }
                });
            });

            const filterNote = document.querySelector('.fdsus-settings-filter-note');
            if (filterNote) {
                filterNote.hidden = !q;
                const fqEl = filterNote.querySelector('.fdsus-settings-filter-note-query');
                if (fqEl) fqEl.textContent = q;
            }

            const noResults = document.querySelector('.fdsus-settings-no-results');
            const allHidden = !!q && visibleSections === 0;
            if (noResults) {
                noResults.classList.toggle('is-visible', allHidden);
                const qEl = noResults.querySelector('.fdsus-settings-no-results-query');
                if (qEl) qEl.textContent = q;
            }

            // Debounced live-region announcement so screen readers get one message per query
            const statusEl = document.getElementById('fdsus-search-status');
            if (statusEl) {
                clearTimeout(statusTimer);
                statusTimer = setTimeout(function () {
                    const i18n = window.wp && window.wp.i18n;
                    if (!q) {
                        statusEl.textContent = '';
                    } else if (allHidden) {
                        statusEl.textContent = i18n
                            ? i18n.sprintf(i18n.__('No settings found for “%s”.', 'sign-up-sheets'), q)
                            : 'No settings found for “' + q + '”.';
                    } else {
                        statusEl.textContent = i18n
                            ? i18n.sprintf(
                                i18n._n('%1$d section found for “%2$s”.', '%1$d sections found for “%2$s”.', visibleSections, 'sign-up-sheets'),
                                visibleSections,
                                q
                            )
                            : visibleSections + (visibleSections === 1 ? ' section' : ' sections') + ' found for “' + q + '”.';
                    }
                }, 400);
            }
        });
    }

    // Clear-search link in filter note
    const clearBtn = document.querySelector('.fdsus-settings-filter-clear');
    if (clearBtn && search) {
        clearBtn.addEventListener('click', function () {
            search.value = '';
            search.dispatchEvent(new Event('input'));
            search.focus();
        });
    }

    // Smooth-scroll to a target element with a fixed max duration, regardless of
    // distance. Native scrollIntoView({behavior:'smooth'}) scales duration with
    // distance, which makes far-away jumps feel like a long, disorienting ride.
    const easeOutCubic = function (t) {
        return 1 - Math.pow(1 - t, 3);
    };

    const smoothScrollTo = function (target, maxDuration) {
        if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            target.scrollIntoView();
            return;
        }

        const startY = window.pageYOffset;
        const endY = startY + target.getBoundingClientRect().top;
        const distance = endY - startY;
        if (distance === 0) return;

        const duration = maxDuration || 350;
        let startTime = null;

        const step = function (timestamp) {
            if (startTime === null) startTime = timestamp;
            const progress = Math.min((timestamp - startTime) / duration, 1);
            window.scrollTo(0, startY + distance * easeOutCubic(progress));
            if (progress < 1) window.requestAnimationFrame(step);
        };

        window.requestAnimationFrame(step);
    };

    // Hash routing: intercept sidebar nav clicks
    document.querySelectorAll('.fdsus-settings-nav a').forEach(function (link) {
        link.addEventListener('click', function (e) {
            e.preventDefault();
            const hash = this.getAttribute('href');
            history.pushState(null, '', hash);
            const target = document.querySelector(hash);
            if (target) {
                smoothScrollTo(target);
            }
        });
    });

    // Scroll to hash on load
    if (window.location.hash) {
        try {
            const target = document.querySelector(window.location.hash);
            if (target) setTimeout(function () { target.scrollIntoView(); }, 50);
        } catch (e) {
            // malformed hash — ignore
        }
    }

    // Scroll spy: highlight active nav item and update URL hash
    if ('IntersectionObserver' in window) {
        let userHasScrolled = false;
        window.addEventListener('scroll', function () { userHasScrolled = true; }, { once: true, passive: true });

        const spyObserver = new IntersectionObserver(function (entries) {
            entries.forEach(function (entry) {
                if (!entry.isIntersecting) return;
                const id = entry.target.dataset.sectionId;
                document.querySelectorAll('.fdsus-settings-nav-item').forEach(function (item) {
                    item.classList.toggle('is-active', item.dataset.section === id);
                });
                if (userHasScrolled) {
                    history.replaceState(null, '', '#section-' + id);
                }
            });
        }, { rootMargin: '-30% 0px -65% 0px', threshold: 0 });

        document.querySelectorAll('.fdsus-settings-section').forEach(function (s) {
            spyObserver.observe(s);
        });
    }

    // Smart sticky sidebar: short sidebars stick at top; tall ones scroll with the
    // page clamped so neither edge leaves the viewport.
    const fdsusStickySidebar = document.querySelector('.fdsus-settings-sidebar');
    if (fdsusStickySidebar) {
        const GAP = 16;
        let lastScrollY = window.scrollY;
        let currentTop;
        let ticking     = false;

        const adminBarH = () => {
            const val = parseFloat(
                getComputedStyle(document.documentElement)
                    .getPropertyValue('--wp-admin--admin-bar--height')
            );
            return isNaN(val) ? 0 : val;
        };

        const updateSticky = () => {
            const scrollY   = window.scrollY;
            const delta     = scrollY - lastScrollY;
            const sidebarH  = fdsusStickySidebar.offsetHeight;
            const viewportH = window.innerHeight;
            const barH      = adminBarH();
            const topMin    = barH + GAP;
            const topMax    = viewportH - sidebarH;

            currentTop = sidebarH > viewportH - barH
                ? Math.min(Math.max(currentTop - delta, topMax), topMin)
                : topMin;

            fdsusStickySidebar.style.top = currentTop + 'px';
            lastScrollY = scrollY;
            ticking     = false;
        };

        const requestUpdate = () => {
            if (!ticking) { window.requestAnimationFrame(updateSticky); ticking = true; }
        };

        currentTop = adminBarH() + GAP;
        fdsusStickySidebar.style.top = currentTop + 'px';

        window.addEventListener('scroll', requestUpdate, { passive: true });
        window.addEventListener('resize', requestUpdate, { passive: true });
    }
}());

// URL cleanup (runs immediately, before DOMContentLoaded, outside modern settings IIFE)
(function cleanupFdsusUrls() {
    const url = new URL(window.location.href);
    let needsCleanup = false;
    if (url.searchParams.has('fdsus-settings-saved')) {
        url.searchParams.delete('fdsus-settings-saved');
        needsCleanup = true;
    }
    if (url.searchParams.has('fdsus-settings-reset')) {
        url.searchParams.delete('fdsus-settings-reset');
        needsCleanup = true;
    }
    if (url.searchParams.has('fdsus-reset')) {
        url.searchParams.delete('fdsus-reset');
        needsCleanup = true;
    }
    if (url.searchParams.has('_fdsus-nonce')) {
        url.searchParams.delete('_fdsus-nonce');
        needsCleanup = true;
    }
    if (needsCleanup) {
        history.replaceState({}, '', url.toString());
    }
})();

// Settings form: data-confirm handler
document.addEventListener('DOMContentLoaded', function () {
    const settingsForm = document.querySelector('.dls-sus-settings, .fdsus-settings-form');
    if (settingsForm) {
        settingsForm.querySelectorAll('[data-confirm]').forEach(function (el) {
            el.addEventListener('click', function (e) {
                if (!window.confirm(el.dataset.confirm)) {
                    e.preventDefault();
                }
            });
        });
    }
});
