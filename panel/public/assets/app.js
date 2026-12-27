/* NetPilot panel — minimal dependency-free interactions */
(function () {
    "use strict";

    var toastTimer = null;
    var lastFocus = null;

    function showToast(message) {
        var toast = document.getElementById("toast");
        if (!toast) {
            return;
        }
        toast.textContent = message;
        toast.classList.add("is-visible");
        window.clearTimeout(toastTimer);
        toastTimer = window.setTimeout(function () {
            toast.classList.remove("is-visible");
        }, 2200);
    }

    function fallbackCopy(text) {
        var area = document.createElement("textarea");
        area.value = text;
        area.setAttribute("readonly", "");
        area.style.position = "fixed";
        area.style.top = "-1000px";
        area.style.left = "-1000px";
        area.style.opacity = "0";
        document.body.appendChild(area);
        area.focus();
        area.select();
        var ok = false;
        try {
            ok = document.execCommand("copy");
        } catch (err) {
            ok = false;
        }
        document.body.removeChild(area);
        return ok;
    }

    function copyText(text) {
        if (!text) {
            return Promise.reject(new Error("empty"));
        }
        if (navigator.clipboard && window.isSecureContext) {
            return navigator.clipboard.writeText(text).catch(function () {
                if (fallbackCopy(text)) {
                    return true;
                }
                throw new Error("copy failed");
            });
        }
        if (fallbackCopy(text)) {
            return Promise.resolve(true);
        }
        return Promise.reject(new Error("copy failed"));
    }

    function flashButton(button) {
        var label = button.querySelector("span");
        if (!label) {
            showToast("已复制到剪贴板");
            return;
        }
        if (!button.dataset.originalLabel) {
            button.dataset.originalLabel = label.textContent;
        }
        label.textContent = "已复制";
        window.clearTimeout(button._copyTimer);
        button._copyTimer = window.setTimeout(function () {
            label.textContent = button.dataset.originalLabel;
        }, 1600);
    }

    function handleCopy(button) {
        var text = button.dataset.copy || "";
        var selector = button.dataset.copyTarget;
        if (!text && selector) {
            var target = document.querySelector(selector);
            text = target ? (target.value || target.textContent || "") : "";
        }
        text = (text || "").trim();
        copyText(text).then(function () {
            flashButton(button);
        }).catch(function () {
            showToast("复制失败，请手动选中链接复制");
        });
    }

    function openModal(modal) {
        if (!modal) {
            return;
        }
        lastFocus = document.activeElement;
        modal.classList.add("is-open");
        modal.setAttribute("aria-hidden", "false");
        document.body.classList.add("modal-open");
        var focusTarget = modal.querySelector("input:not([type=hidden]), .modal-close");
        if (focusTarget) {
            window.setTimeout(function () {
                focusTarget.focus();
            }, 80);
        }
    }

    function closeModal(modal) {
        if (!modal) {
            return;
        }
        modal.classList.remove("is-open");
        modal.setAttribute("aria-hidden", "true");
        if (!document.querySelector(".modal.is-open")) {
            document.body.classList.remove("modal-open");
        }
        if (lastFocus && typeof lastFocus.focus === "function") {
            lastFocus.focus();
        }
        lastFocus = null;
    }

    function openQrModal(link, title) {
        var modal = document.getElementById("qr-modal");
        var canvas = document.getElementById("qr-canvas");
        if (!modal || !canvas) {
            return;
        }
        var titleEl = document.getElementById("qr-title");
        var linkEl = document.getElementById("qr-link-text");
        if (titleEl) {
            titleEl.textContent = title || "节点二维码";
        }
        if (linkEl) {
            linkEl.textContent = link;
        }
        canvas.innerHTML = "";
        if (typeof window.QRCode !== "function") {
            showToast("二维码组件加载失败，请刷新后重试");
            return;
        }
        try {
            new window.QRCode(canvas, {
                text: link,
                width: 226,
                height: 226,
                colorDark: "#04130f",
                colorLight: "#ffffff",
                correctLevel: window.QRCode.CorrectLevel.M
            });
        } catch (err) {
            showToast("二维码生成失败，请改用复制链接");
            return;
        }
        openModal(modal);
    }

    document.addEventListener("click", function (event) {
        var copyButton = event.target.closest("[data-copy], [data-copy-target]");
        if (copyButton) {
            event.preventDefault();
            handleCopy(copyButton);
            return;
        }

        var qrButton = event.target.closest("[data-qr-link]");
        if (qrButton) {
            event.preventDefault();
            openQrModal(qrButton.dataset.qrLink || "", qrButton.dataset.qrTitle || "节点二维码");
            return;
        }

        var openButton = event.target.closest("[data-open-modal]");
        if (openButton) {
            event.preventDefault();
            openModal(document.getElementById(openButton.dataset.openModal));
            return;
        }

        var closeButton = event.target.closest("[data-close-modal]");
        if (closeButton) {
            event.preventDefault();
            closeModal(closeButton.closest(".modal"));
            return;
        }

        var toggle = event.target.closest("[data-toggle-password]");
        if (toggle) {
            var wrap = toggle.closest(".input-wrap");
            var input = wrap ? wrap.querySelector("input") : null;
            if (input) {
                var show = input.type === "password";
                input.type = show ? "text" : "password";
                toggle.setAttribute("aria-label", show ? "隐藏密码" : "显示密码");
                toggle.setAttribute("aria-pressed", show ? "true" : "false");
            }
        }
    });

    document.addEventListener("submit", function (event) {
        var form = event.target;
        if (!form || !form.dataset) {
            return;
        }
        if (form.dataset.confirm) {
            if (!window.confirm(form.dataset.confirm)) {
                event.preventDefault();
                event.stopImmediatePropagation();
                return;
            }
        }
        if (form.dataset.prompt) {
            var answer = window.prompt(form.dataset.prompt, form.dataset.promptDefault || "");
            if (answer === null || answer.trim() === "") {
                event.preventDefault();
                event.stopImmediatePropagation();
                return;
            }
            var selector = form.dataset.promptTarget;
            var target = selector ? document.querySelector(selector) : null;
            if (target) {
                target.value = answer.trim();
            }
        }
    });

    document.addEventListener("keydown", function (event) {
        if (event.key === "Escape") {
            var open = document.querySelector(".modal.is-open");
            if (open) {
                closeModal(open);
            }
        }
    });

    var autoModalId = document.body ? document.body.dataset.autoModal : "";
    if (autoModalId) {
        var autoModal = document.getElementById(autoModalId);
        if (autoModal) {
            openModal(autoModal);
        }
    }
})();
