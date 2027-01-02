// GNU GPL v3 or later. This content script is injected only after a toolbar click.
(() => {
    'use strict';
    if (document.documentElement.dataset.mmogameMultiInput !== '1') {
        return;
    }
    const wordpress = document.documentElement.dataset.mmogameMultiInputPlatform === 'wordpress';
    function context() {
        if (!wordpress) return {};
        if(document.documentElement.dataset.mmogameMultiInput !== '1')return null;
        const open=document.querySelectorAll('.mmogame-overlay.is-open');
        if(open.length!==1)return null;
        const w=open[0].closest('.mmogame-wrapper');
        if(!w||!open[0].querySelector('.mmogame-root'))return null;
        try {
            const u=new URL(w.dataset.pluginUrl,location.href);
            if(u.origin!==location.origin||u.username||u.password||u.search||u.hash||
               !/\/octopus-learning-games\/$/.test(u.pathname))return null;
            return {platform:'wordpress',sitePath:u.pathname};
        }catch(_){return null;}
    }
    if(!context())return;
    const emit = detail => document.dispatchEvent(new CustomEvent('mmogame-multi-event', {
        detail: JSON.stringify(detail)
    }));
    // The status query runs only after a deliberate toolbar click. It never starts capture.
    function announce() {
        const extensionVersion = chrome.runtime.getManifest().version;
        emit({type: 'bridge', extensionVersion});
        try {
            chrome.runtime.sendMessage({type: 'mmogame-multi-status', ...context()}, response => {
                const failed = Boolean(chrome.runtime.lastError);
                emit({type: 'status', extensionVersion,
                    nativeVersion: !failed && response ? response.nativeVersion : null});
            });
        } catch (e) {
            emit({type: 'status', extensionVersion, nativeVersion: null});
        }
    }
    if (globalThis.mmogameMultiInputBridge) {
        announce();
        return;
    }
    globalThis.mmogameMultiInputBridge = true;
    let port = null;
    function stop(notify = false) {
        if (port) {
            const previous = port;
            port = null;
            previous.disconnect();
            if (notify) {
                emit({type: 'disconnect'});
            }
        }
    }
    function allowed() {
        return Boolean(context()) && !document.hidden && document.hasFocus() &&
            document.pointerLockElement === document.documentElement;
    }
    document.addEventListener('mmogame-multi-control', event => {
        let data;
        try {
            data = JSON.parse(event.detail);
        } catch (e) {
            return;
        }
        if (data?.type === 'stop') {
            stop();
        } else if (data?.type === 'start' && !port && allowed() &&
                typeof data.mice === 'boolean' && typeof data.keyboards === 'boolean' &&
                (data.mice || data.keyboards)) {
            try {
                const session = chrome.runtime.connect({name: 'mmogame-multiinput'});
                port = session;
                session.onMessage.addListener(message => {
                    if (port === session && allowed()) {
                        emit(message);
                    }
                });
                session.onDisconnect.addListener(() => {
                    void chrome.runtime.lastError;
                    if (port === session) {
                        port = null;
                        emit({type: 'disconnect'});
                    }
                });
                session.postMessage({type: 'start', mice: data.mice, keyboards: data.keyboards,
                    ...(data.mice && data.touchpad === true ? {touchpad: true} : {}),
                    ...(data.restore === true ? {restore: true} : {}), ...context()});
            } catch (e) {
                emit({type: 'error'});
            }
        }
    });
    document.addEventListener('pointerlockchange', () => {
        if (!allowed()) {
            stop(true);
        }
    });
    document.addEventListener('visibilitychange', () => {
        if (!allowed()) {
            stop(true);
        }
    });
    window.addEventListener('blur', () => stop(true));
    window.addEventListener('pagehide', () => stop());
    if(wordpress)new MutationObserver(()=>{
        if(port&&!context())stop(true);
    }).observe(document.body,{childList:true,subtree:true,attributes:true,attributeFilter:['class','aria-hidden']});
    announce();
})();
