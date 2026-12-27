            </main>
            <footer class="page-foot">
                <span>NetPilot <span class="dot-sep">·</span> 自托管节点控制台</span>
                <span class="foot-proto">VLESS <i></i> REALITY <i></i> Vision</span>
            </footer>
        </div>
    </div>

    <div class="modal" id="qr-modal" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="qr-title">
        <div class="modal-backdrop" data-close-modal></div>
        <div class="modal-card modal-qr" role="document">
            <button type="button" class="modal-close" data-close-modal aria-label="关闭二维码窗口"><?= np_icon('close', 20) ?></button>
            <span class="eyebrow">SCAN TO IMPORT</span>
            <h2 id="qr-title">节点二维码</h2>
            <p class="modal-desc">打开 Shadowrocket（小火箭），扫描二维码即可导入当前客户端。</p>
            <div class="qr-frame"><div id="qr-canvas" aria-label="节点二维码"></div></div>
            <div class="qr-link">
                <code id="qr-link-text"></code>
                <button class="btn btn-primary btn-sm" type="button" data-copy-target="#qr-link-text"><?= np_icon('copy', 16) ?><span>复制链接</span></button>
            </div>
            <p class="qr-hint">请勿将二维码或链接分享给不信任的人。</p>
        </div>
    </div>

    <div id="toast" class="toast" role="status" aria-live="polite"></div>
    <script src="/assets/qrcode.min.js"></script>
    <script src="/assets/app.js?v=1.0.0"></script>
</body>
</html>
