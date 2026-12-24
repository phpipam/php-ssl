/**
 * Table export to CSV / Excel, see class.TableExport.php.
 */

// text of a cell, icons without text are replaced by their tooltip
function tableExportText(html) {
    // the parsed document is inert: nothing in it is loaded or executed
    var body = new DOMParser().parseFromString(String(html === undefined || html === null ? '' : html), 'text/html').body;
    body.querySelectorAll('svg, script, style, .dropdown-menu').forEach(function (el) { el.remove(); });
    var parts = [], walker = document.createTreeWalker(body, NodeFilter.SHOW_TEXT);
    while (walker.nextNode()) { parts.push(walker.currentNode.nodeValue); }
    var text = parts.join(' ').replace(/\s+/g, ' ').trim();
    if (text === '') {
        var tip = body.querySelector('[data-tippy-content], [title]');
        if (tip) { text = tip.getAttribute('data-tippy-content') || tip.getAttribute('title') || ''; }
    }
    return text === '—' ? '' : text;
}

// columns and rows of a table that is complete in the browser: all pages, search applied
function tableExportData($table, tenantLabel) {
    var columns = $table.bootstrapTable('getVisibleColumns').map(function (c) {
        return { field: c.field, skip: c.export === false, title: c.exportTitle || tableExportText(c.title) || c.titleTooltip || '' };
    }).filter(function (c) { return !c.skip && c.title !== ''; });
    var first = $table.bootstrapTable('getOptions').columns[0][0].field;

    // rows with a colspan are not data, they hold the tenant of the rows below them
    var tenants = new Map(), tenant = null, grouped = false;
    $table.bootstrapTable('getData', { unfiltered: true, includeHiddenRows: true }).forEach(function (row) {
        if (row['_' + first + '_colspan']) {
            var el = new DOMParser().parseFromString(String(row[first]), 'text/html').querySelector('[data-export-tenant]');
            if (el) { tenant = el.textContent.trim(); grouped = true; }
            return;
        }
        tenants.set(row, tenant);
    });

    var rows = $table.bootstrapTable('getData').filter(function (row) { return tenants.has(row); }).map(function (row) {
        var cells = columns.map(function (c) { return tableExportText(row[c.field]); });
        return grouped ? [tenants.get(row) || ''].concat(cells) : cells;
    });
    var titles = columns.map(function (c) { return c.title; });
    return { columns: grouped ? [tenantLabel].concat(titles) : titles, rows: rows };
}

$(document).on('click', '.table-export', function (e) {
    e.preventDefault();
    var $link   = $(this);
    var $button = $link.closest('.dropdown').find('.dropdown-toggle');
    var $table  = $link.data('table') ? $($link.data('table')) : $link.closest('.bootstrap-table').find('.fixed-table-body > table');
    var url     = $table.data('export-url');
    var request = { method: 'POST' };

    if (url) {
        // paginated on the server: repeat the last request, the endpoint returns all rows
        request.body = new URLSearchParams({ export: $link.data('format') });
        $.each($table.data('last-request') || {}, function (k, v) {
            if (v !== undefined && v !== null) { request.body.append(k, v); }
        });
    }
    else {
        url = '/route/ajax/table-export.php';
        var data = tableExportData($table, $link.data('tenant'));
        data.export = $link.data('format');
        // /{tenant}/{route}/{app}/ => route_app
        data.name = location.pathname.split('/').filter(Boolean).slice(1, 3).join('_');
        request.headers = { 'Content-Type': 'application/json' };
        request.body = JSON.stringify(data);
    }

    $button.addClass('disabled');
    fetch(url, request).then(function (r) {
        var name = /filename="([^"]+)"/.exec(r.headers.get('Content-Disposition') || '');
        // errors are sent as JSON
        if (!r.ok || !name) {
            return r.json().catch(function () { return {}; }).then(function (d) { throw new Error(d.error || ('HTTP ' + r.status)); });
        }
        return r.blob().then(function (blob) {
            var a = document.createElement('a');
            a.href = URL.createObjectURL(blob);
            a.download = name[1];
            document.body.appendChild(a);
            a.click();
            a.remove();
            setTimeout(function () { URL.revokeObjectURL(a.href); }, 10000);
        });
    }).catch(function (err) {
        alert($link.data('error') + ': ' + err.message);
    }).then(function () {
        $button.removeClass('disabled');
    });
});

// export button in the toolbar of every table that has none on the page; registered before
// the tables are initialised, the toolbar can be rebuilt later
$(document).on('post-body.bs.table', 'table', function () {
    var $table = $(this), template = document.getElementById('table-export-template');
    var $toolbar = $table.closest('.bootstrap-table').find('.fixed-table-toolbar').first();
    if (!template || !$toolbar.length || $toolbar.find('.table-export').length) return;
    if (this.id && $('.table-export[data-table="#' + this.id + '"]').length) return;
    // paginated on the server without an export endpoint
    if (!$table.data('export-url') && $table.data('side-pagination') === 'server') return;
    $('<div class="float-start" style="margin:10px">').append(template.content.cloneNode(true)).appendTo($toolbar);
});


$(document).ready(function () {

    /* loading spinner functions */
    function showSpinner() { $('div.loading').css("display", "flex") }
    function hideSpinner() { $('div.loading').fadeOut('fast'); }


    /**
     * Select all checkboxes
     */
    $('input.select-all').change(function () {
        if (this.checked) { $('.select-current').prop("checked", true); }
        else { $('.select-current').prop("checked", false); }
    })

    /**
     * Load modal window
     */
    $(document).on("click", '[data-bs-toggle=modal]', function () {
        // index
        var index = $(this).attr('data-bs-target')
        // default modeal1
        if (index === undefined) { index = "#modal1"; }
        // set default
        modal_html = '<div class="modal-status"></div>'
        modal_html += '<div class="modal-header">Loading</div>'
        modal_html += '<div class="modal-body text-center">'
        modal_html += '     <div class="text-secondary mb-3">Please wait, loading content...</div>'
        modal_html += '     <div class="progress progress-sm" style="height:.25rem">'
        modal_html += '         <div class="progress-bar progress-bar-indeterminate"></div>'
        modal_html += '     </div>'
        modal_html += '</div>'
        modal_html += '<div class="modal-footer"><button type="button" class="btn btn-sm btn-default btn-outline-secondary" onclick="$(&quot;#modal1&quot;).modal(&quot;hide&quot;);">Close window</button></div>';

        // set default content
        $(index + ' .modal-content').html(modal_html);
        // load
        $(index + ' .modal-content').load($(this).attr('href'), function (response, status, xhr) {
            if (status == "error") {
                $(index + ' .modal-status').addClass("bg-danger")
                $(index + ' .modal-header').html("Error");
                // server error page with an error reference (functions/error_handler.php)
                var server_error = $('<div>').html(xhr.responseText || '').find('.php-error');
                if (server_error.length) {
                    $(index + ' .modal-body').html(server_error.first());
                }
                else {
                    $(index + ' .modal-body').html("<div class='alert alert-danger'>" + "There was an error loading resource: " + xhr.status + " " + xhr.statusText + "</div>");
                }
            }
            else {
                //hideSpinner ()
            }
        });
        // show
        $(index).modal('show');
        // dont reload
        return false;
    });

    /**
     * Reload popup window
     */
    $(document).on("click", '.reload-window', function () {
        location.reload();
        return false;
    })


    /**
     * Tooltips
     * @type {Array}
     */
    // Tabler auto-initializes Bootstrap tooltips on [data-bs-toggle="tooltip"], which moves
    // the title attribute to data-bs-original-title (and shows a second bubble). Dispose those
    // so that only tippy is used, and read the text from whichever attribute still holds it.
    var bsLib = window.bootstrap || (window.tabler && window.tabler.bootstrap);
    $('[data-bs-toggle="tooltip"]').each(function () {
        if (bsLib && bsLib.Tooltip) {
            var inst = bsLib.Tooltip.getInstance(this);
            if (inst) { inst.dispose(); }
        }
    });
    tippy('[data-bs-toggle="tooltip"]', {
        duration: 0,
        arrow: false,
        followCursor: false,
        allowHTML: true,
        offset: [0, 10],
        content: (reference) =>
            reference.getAttribute('title') ||
            reference.getAttribute('data-bs-original-title') ||
            reference.getAttribute('data-tblr-original-title') ||
            reference.getAttribute('aria-label') || '',
    })

    /**
     * Ignore open_popup for now
     */
    $('.open_popup').click(function () {
        return false;
    })


    /**
     * Expired certs link
     * @method
     * @return void
     */
    $('.circle-expire').click(function () {
        $('.bootstrap-table input[type=search]').val($(this).attr('data-dst-text')).focus();
    })



    // login
    $('form#login').submit(function () {
        showSpinner();
        var logindata = $(this).serialize();

        $('div#loginCheck').hide();
        //post to check form
        $.post('/route/login/login_check.php', logindata, function (data) {
            $('div#loginCheck').html(data).fadeIn('fast');
            // 2FA required — reload login page; index.php will show the challenge
            if ($('#2fa_required').length > 0) {
                window.location.reload();
                return;
            }
            //reload after 1 seconds if succeeded!
            if (data.search("alert alert-success") != -1) {
                var url = $('#login_redirect').length > 0 ? $('#login_redirect').text() : "/";
                setTimeout(function () { window.location = url; }, 1000)
            }
            else {
                hideSpinner();
            }
        });
        return false;
    })


    // expand
    $('.expand_hosts, .shrink_hosts').click(function () {
        // show
        if ($(this).hasClass('expand_hosts')) {
            $(this).removeClass('expand_hosts').addClass('shrink_hosts')
            $('td.td-hosts, th.td-hosts').removeClass('visually-hidden');

            $(this).find('svg').remove()
            $(this).prepend('<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="icon icon-tabler icons-tabler-outline icon-tabler-arrows-minimize"><path stroke="none" d="M0 0h24v24H0z" fill="none"/><path d="M5 9l4 0l0 -4" /><path d="M3 3l6 6" /><path d="M5 15l4 0l0 4" /><path d="M3 21l6 -6" /><path d="M19 9l-4 0l0 -4" /><path d="M15 9l6 -6" /><path d="M19 15l-4 0l0 4" /><path d="M15 15l6 6" /></svg>');

            $(this).html($(this).html().replace("Expand", "Shrink"))
            createCookie("show_hosts", "1", 30)
        }
        // hide
        else {
            $(this).removeClass('shrink_hosts').addClass('expand_hosts')
            $('td.td-hosts, th.td-hosts').addClass('visually-hidden');

            $(this).find('svg').remove()
            $(this).prepend('<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="icon icon-tabler icons-tabler-outline icon-tabler-arrows-maximize"><path stroke="none" d="M0 0h24v24H0z" fill="none"/><path d="M16 4l4 0l0 4" /><path d="M14 10l6 -6" /><path d="M8 20l-4 0l0 -4" /><path d="M4 20l6 -6" /><path d="M16 20l4 0l0 -4" /><path d="M14 14l6 6" /><path d="M8 4l-4 0l0 4" /><path d="M4 4l6 6" /></svg>');

            $(this).html($(this).html().replace("Shrink", "Expand"))
            createCookie("show_hosts", "0", 30)
        }
        // dont reload
        return false;
    })


    // Mark all as read
    $('a#read-all').click(function () {
        $.get('/route/modals/logs/read-all.php?id=' + $(this).attr('data-id'), function (data) {
        })
            .done(function (data) {
                $('#dropdown_new_log_indicator').remove();
                $('#dropdown_new_logs .badge-blink').removeClass('badge-blink').removeClass('bg-red');
                $('table .badge-blink').removeClass('badge-blink').removeClass('bg-red');
                $('.read-error').html("<div class='alert alert-danger' style='margin-top:10px;'>" + data + "</div>");
                $('a#read-all').addClass('disabled')
                $('.read-error').html("<div class='alert alert-success' style='margin-top:10px;'>" + data + "</div>").fadeIn('fast').delay(1000).fadeOut('fast', function () { $('#dropdown').removeClass('show') });
                // reload logs table if it exists
                if ($('#table').length) {
                    $('#table').bootstrapTable('refresh');
                }
            })
            .fail(function (data) {
                $('.read-error').html("<div class='alert alert-danger' style='margin-top:10px;'>" + data + "</div>").fadeIn('fast').delay(3000).fadeOut('fast');
            })
        return false;
    });



    /* @cookies */
    function createCookie(name, value, days) {
        var date;
        var expires;

        if (typeof days !== 'undefined') {
            date = new Date();
            date.setTime(date.getTime() + (days * 24 * 60 * 60 * 1000));
            expires = "; expires=" + date.toGMTString();
        }
        else {
            var expires = "";
        }

        document.cookie = name + "=" + value + expires + "; path=/";
    }


    // end jQuery
})


/**
 * Cron next-check countdown
 * Requires later.js to be loaded on the page.
 */
function formatHMS(totalSeconds) {
    const h = Math.floor(totalSeconds / 3600);
    const m = Math.floor((totalSeconds % 3600) / 60);
    const s = totalSeconds % 60;

    return (
        String(h).padStart(2, '0') + ":" +
        String(m).padStart(2, '0') + ":" +
        String(s).padStart(2, '0')
    );
}

function updateNextCheckSeconds(bg_info = "bg-info-lt") {
    var forceIcon = '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="icon icon-tabler icons-tabler-outline icon-tabler-circle-asterisk"><path stroke="none" d="M0 0h24v24H0z" fill="none"/><path d="M12 8.5v7" /><path d="M9 10l6 4" /><path d="M9 14l6 -4" /><path d="M3 12a9 9 0 1 0 18 0a9 9 0 0 0 -18 0" /></svg>';
    $("tr").each(function () {
        var $nextTd  = $(this).find("td.nextCheck");
        var forceRun = $nextTd.data("force") == 1;
        var cronExpr = $nextTd.text().trim();

        if (forceRun) {
            $(this).find("td.lastCheckSec").html("<span class='badge mono text-orange 111bg-orange-lt' style='width:100%'>" + forceIcon + "</span>");
            return;
        }
        if (!cronExpr) {
            $(this).find("td.lastCheckSec").html("<span class='badge mono text-red "+bg_info+"' style='width:100%'>Never</span>");
            return;
        }

        try {
            var sched = later.parse.cron(cronExpr);
            var next  = later.schedule(sched).next(1);

            if (!next) {
                $(this).find("td.lastCheckSec").html(" -- ");
                return;
            }

            var now     = new Date();
            var diffSec = Math.max(0, Math.floor((next - now) / 1000));

            if (diffSec > 1800)
                $(this).find("td.lastCheckSec").html("<span class='badge mono "+bg_info+"' style='width:100%'>" + formatHMS(diffSec) + "</span>");
            else if (diffSec > 900)
                $(this).find("td.lastCheckSec").html("<span class='badge mono text-info "+bg_info+"' style='width:100%'>" + formatHMS(diffSec) + "</span>");
            else
                $(this).find("td.lastCheckSec").html("<span class='badge mono text-green "+bg_info+"' style='width:100%'>" + formatHMS(diffSec) + "</span>");

        } catch (e) {
            $(this).find("td.lastCheckSec").html("-");
        }
    });
}