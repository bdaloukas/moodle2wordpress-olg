// GNU GPL v3 or later. No host permissions: only the explicitly selected active tab.
'use strict';
const host = 'org.mmogame.multiinput';
function gameUrl(url) {
    try {
        const path = new URL(url).pathname;
        return /\/mod\/mmogame\/(?:gate\.php|collaboration\.php|type\/quiz\/arguegraph\.php)$/.test(path);
    } catch (e) {
        return false;
    }
}
function stationScope(url) {
    const page = new URL(url);
    const base = page.pathname.lastIndexOf('/mod/mmogame/');
    return base >= 0 ? page.origin + page.pathname.slice(0, base) : page.origin;
}
// WordPress permalinks have no reliable game-specific path. Only an explicit
// active-tab click plus a matching open OLG overlay enables our content script.
function securePage(url) {
    try {
        const u=new URL(url);
        return !u.username && !u.password && (u.protocol==='https:' ||
            (u.protocol==='http:' && ['localhost','127.0.0.1','[::1]'].includes(u.hostname)));
    } catch (_) { return false; }
}
function wpScope(url, meta) {
    if (!securePage(url) || meta?.platform!=='wordpress' || typeof meta.sitePath!=='string') return null;
    const path=meta.sitePath;
    if(path.length>512 || !/^\/(?:[A-Za-z0-9._~-]+\/)*octopus-learning-games\/$/.test(path) ||
        path.split('/').some(part=>part==='.'||part==='..')) return null;
    return new URL(url).origin + path;
}
function scope(url, meta) {
    return gameUrl(url) ? stationScope(url) : wpScope(url,meta);
}
function wpProbe() {
    if(document.documentElement.dataset.mmogameMultiInput!=='1' ||
       document.documentElement.dataset.mmogameMultiInputPlatform!=='wordpress') return false;
    const open=document.querySelectorAll('.mmogame-overlay.is-open');
    if(open.length!==1) return false;
    const w=open[0].closest('.mmogame-wrapper');
    if(!w||!open[0].querySelector('.mmogame-root')) return false;
    try {
        const u=new URL(w.dataset.pluginUrl,location.href);
        return u.origin===location.origin && !u.username && !u.password &&
            !u.search && !u.hash && /\/octopus-learning-games\/$/.test(u.pathname);
    } catch (_) { return false; }
}
chrome.action.onClicked.addListener(async tab => {
    if (!tab.id || (!gameUrl(tab.url) && !securePage(tab.url))) {
        if (tab.id) {
            await chrome.action.setBadgeText({tabId: tab.id, text: '!'});
        }
        return;
    }
    try {
        if (!gameUrl(tab.url)) {
            const result=await chrome.scripting.executeScript({target:{tabId:tab.id},func:wpProbe});
            if(!result[0]?.result) throw Error('Not an open OLG game');
        }
        await chrome.scripting.executeScript({target: {tabId: tab.id}, files: ['bridge.js']});
        await chrome.action.setBadgeText({tabId: tab.id, text: ''});
    } catch (e) {
        await chrome.action.setBadgeText({tabId: tab.id, text: '!'});
    }
});
// Respond only to our explicitly injected top-frame content script on supported pages.
chrome.runtime.onMessage.addListener((message, sender, reply) => {
    if (message?.type !== 'mmogame-multi-status' || !sender.tab || sender.frameId !== 0 ||
            !scope(sender.url,message)) {
        return false;
    }
    try {
        chrome.runtime.sendNativeMessage(host, {type: 'status'}, response => {
            const failed = Boolean(chrome.runtime.lastError);
            reply({nativeVersion: !failed && response?.type === 'status' ? response.version : null});
        });
        return true;
    } catch (e) {
        reply({nativeVersion: null});
        return false;
    }
});
chrome.runtime.onConnect.addListener(port => {
    if (port.name !== 'mmogame-multiinput' || !port.sender.tab || port.sender.frameId !== 0 ||
            (!gameUrl(port.sender.url) && !securePage(port.sender.url))) {
        port.disconnect();
        return;
    }
    let native = null;
    let closed = false;
    const finish = () => {
        if (closed) {
            return;
        }
        closed = true;
        if (native) {
            native.disconnect();
        }
        port.disconnect();
    };
    port.onDisconnect.addListener(() => {
        closed = true;
        if (native) {
            native.disconnect();
        }
    });
    port.onMessage.addListener(data => {
        if (closed) {
            return;
        }
        if (data && data.type === 'start' && !native && typeof data.mice === 'boolean' &&
                typeof data.keyboards === 'boolean' && (data.mice || data.keyboards) && scope(port.sender.url,data)) {
            try {
                native = chrome.runtime.connectNative(host);
                native.onMessage.addListener(message => {
                    if (!closed && message && ['ready', 'mouse', 'mouseinfo', 'key', 'disconnect', 'error'].includes(message.type)) {
                        port.postMessage(message);
                    }
                });
                native.onDisconnect.addListener(() => {
                    // Consume lastError without logging device data.
                    const failed = Boolean(chrome.runtime.lastError);
                    native = null;
                    if (!closed) {
                        port.postMessage({type: failed ? 'error' : 'disconnect'});
                        finish();
                    }
                });
                native.postMessage({type: 'start', mice: data.mice, keyboards: data.keyboards,
                    ...(data.mice && data.touchpad === true ? {touchpad: true} : {}),
                    ...(data.restore === true ? {restore: true} : {}), scope: scope(port.sender.url,data)});
            } catch (e) {
                port.postMessage({type: 'error'});
                finish();
            }
        } else if (data && data.type === 'stop') {
            finish();
        }
    });
});
