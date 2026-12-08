<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>{{ $course->title }} | مشغل سكورم</title>
    <style>
        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }
        body, html {
            width: 100%;
            height: 100%;
            overflow: hidden;
            background-color: #0b0f19;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
        }
        #player-container {
            position: relative;
            width: 100%;
            height: 100%;
            display: flex;
            flex-direction: column;
        }
        #scorm-frame {
            width: 100%;
            height: 100%;
            border: none;
            flex: 1;
            background: #000;
        }
        #player-header {
            display: none; /* Can be toggled for web desktop view */
            height: 48px;
            background: #111827;
            color: #fff;
            align-items: center;
            justify-content: space-between;
            padding: 0 16px;
            font-size: 14px;
            border-bottom: 1px solid #1f2937;
        }
        .sync-badge {
            font-size: 12px;
            color: #10b981;
            display: flex;
            align-items: center;
            gap: 6px;
        }
        .pulse-dot {
            width: 8px;
            height: 8px;
            border-radius: 50%;
            background: #10b981;
            box-shadow: 0 0 8px #10b981;
        }
    </style>
</head>
<body>

<div id="player-container">
    <div id="player-header">
        <div>{{ $course->title }}</div>
        <div class="sync-badge">
            <span class="pulse-dot"></span>
            <span id="sync-status">متزامن مع السيرفر</span>
        </div>
    </div>
    <iframe id="scorm-frame" src="{{ $launchUrl }}" allow="autoplay; fullscreen" allowfullscreen></iframe>
</div>

<script>
(function() {
    // -------------------------------------------------------------
    // SCORM 1.2 Unified Bridge for Articulate Storyline
    // Communicates with Laravel API & Flutter InAppWebView seamlessly
    // -------------------------------------------------------------

    var courseId = {{ $course->id }};
    var saveTrackUrl = "{{ url('/api/v1/lms/scorm/' . $course->id . '/track') }}";
    var userToken = "{{ $apiToken ?? '' }}";

    // Initial state from backend database
    var cmiData = @json($initialCmiData ?? []);
    var isDirty = false;
    var isInitialized = false;
    var isFinished = false;
    var lastError = "0";

    function updateSyncStatus(text, color) {
        var el = document.getElementById('sync-status');
        if (el) {
            el.innerText = text;
            if (color) el.style.color = color;
        }
    }

    function saveToServer() {
        if (!isDirty && !isFinished) return;

        updateSyncStatus('جاري الحفظ...', '#f59e0b');

        var payload = {
            lesson_status: cmiData['cmi.core.lesson_status'] || 'incomplete',
            lesson_location: cmiData['cmi.core.lesson_location'] || '',
            score_raw: cmiData['cmi.core.score.raw'] ? parseFloat(cmiData['cmi.core.score.raw']) : null,
            score_min: cmiData['cmi.core.score.min'] ? parseFloat(cmiData['cmi.core.score.min']) : null,
            score_max: cmiData['cmi.core.score.max'] ? parseFloat(cmiData['cmi.core.score.max']) : null,
            suspend_data: cmiData['cmi.suspend_data'] || '',
            session_time: cmiData['cmi.core.session_time'] || '',
            total_time: cmiData['cmi.core.total_time'] || '',
            cmi_data: cmiData
        };

        fetch(saveTrackUrl, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'Authorization': 'Bearer ' + userToken
            },
            body: JSON.stringify(payload)
        })
        .then(function(res) { return res.json(); })
        .then(function(data) {
            isDirty = false;
            updateSyncStatus('تم الحفظ بنجاح', '#10b981');

            // Notify Flutter Mobile App if inside InAppWebView
            if (window.flutter_inappwebview && window.flutter_inappwebview.callHandler) {
                window.flutter_inappwebview.callHandler('SCORM_Progress', payload);
            }
        })
        .catch(function(err) {
            console.error('[SCORM Bridge] Save failed:', err);
            updateSyncStatus('خطأ في المزامنة', '#ef4444');
        });
    }

    // Auto-save every 15 seconds if data changed
    setInterval(saveToServer, 15000);

    // Provide standard SCORM 1.2 window.API
    window.API = {
        LMSInitialize: function(param) {
            console.log('[SCORM] LMSInitialize:', param);
            isInitialized = true;
            lastError = "0";
            return "true";
        },

        LMSFinish: function(param) {
            console.log('[SCORM] LMSFinish:', param);
            isFinished = true;
            isDirty = true;
            saveToServer();

            setTimeout(function() {
                if (window.flutter_inappwebview && window.flutter_inappwebview.callHandler) {
                    window.flutter_inappwebview.callHandler('SCORM_Finish', { status: cmiData['cmi.core.lesson_status'] || 'completed' });
                }
            }, 300);
            return "true";
        },

        LMSGetValue: function(element) {
            lastError = "0";
            var val = cmiData[element] !== undefined ? String(cmiData[element]) : "";
            console.log('[SCORM] LMSGetValue:', element, '=>', val.length > 50 ? val.substring(0, 50) + '...' : val);
            return val;
        },

        LMSSetValue: function(element, value) {
            lastError = "0";
            cmiData[element] = String(value);
            isDirty = true;
            console.log('[SCORM] LMSSetValue:', element, '=>', value.length > 50 ? value.substring(0, 50) + '...' : value);

            // Immediate save on milestone events
            if (element === 'cmi.core.lesson_status' || element === 'cmi.core.score.raw') {
                saveToServer();
            }
            return "true";
        },

        LMSCommit: function(param) {
            console.log('[SCORM] LMSCommit called');
            lastError = "0";
            saveToServer();
            return "true";
        },

        LMSGetLastError: function() { return lastError; },
        LMSGetErrorString: function() { return "No error"; },
        LMSGetDiagnostic: function() { return "OK"; }
    };

    // Global exit function accessible from iframe or child elements
    window.exitScormPlayer = function() {
        console.log('[SCORM] exitScormPlayer triggered');
        cmiData['cmi.core.lesson_status'] = 'completed';
        cmiData['cmi.core.score.raw'] = '100';
        isDirty = true;
        saveToServer();

        setTimeout(function() {
            if (window.flutter_inappwebview && window.flutter_inappwebview.callHandler) {
                window.flutter_inappwebview.callHandler('SCORM_Finish', { status: 'completed' });
            } else if (window.parent && window.parent !== window) {
                window.parent.postMessage({ action: 'SCORM_Finish' }, '*');
            }
        }, 400);
    };

    window.addEventListener('message', function(event) {
        if (event.data && (event.data.action === 'SCORM_Finish' || event.data.action === 'FINISH_COURSE')) {
            window.exitScormPlayer();
        }
    });

    // Save on window unload / close
    window.addEventListener('beforeunload', function() {
        if (isDirty) {
            saveToServer();
        }
    });

})();
</script>

</body>
</html>
