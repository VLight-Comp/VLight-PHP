<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Web 3D FPS - Three.js</title>
    <style>
        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
            user-select: none;
            -webkit-user-select: none;
            -webkit-tap-highlight-color: transparent;
        }
        body {
            overflow: hidden;
            background-color: #11111b;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            color: #cdd6f4;
            touch-action: none;
        }
        #hud {
            position: absolute;
            top: 20px;
            left: 20px;
            background: rgba(24, 24, 37, 0.85);
            padding: 16px 20px;
            border-radius: 12px;
            border: 1px solid #313244;
            z-index: 25;
            max-width: 340px;
        }
        #hud h2 { font-size: 18px; color: #f38ba8; margin-bottom: 8px; }
        .score-board { font-size: 20px; font-weight: bold; color: #a6e3a1; margin-bottom: 8px; }
        .hp-bar { width: 200px; height: 10px; background: #313244; border-radius: 5px; overflow: hidden; margin-bottom: 12px; }
        #hpFill { width: 100%; height: 100%; background: #a6e3a1; transition: width 0.15s; }
        .controls-list { font-size: 13px; line-height: 1.7; color: #bac2de; }
        .key {
            background: #313244;
            color: #f9e2af;
            padding: 2px 6px;
            border-radius: 4px;
            font-weight: bold;
            font-family: monospace;
        }
        .upload-box { margin-top: 14px; padding-top: 12px; border-top: 1px solid #313244; }
        .upload-btn {
            display: inline-block;
            background: #f38ba8;
            color: #11111b;
            font-weight: bold;
            font-size: 13px;
            padding: 8px 14px;
            border-radius: 6px;
            cursor: pointer;
            border: none;
            margin: 0 4px 6px 0;
            font-family: inherit;
        }
        .upload-btn.alt { background: #89b4fa; }
        .upload-btn:hover { opacity: 0.85; }
        input[type="file"] { display: none; }
        #modelStatus { font-size: 12px; color: #bac2de; line-height: 1.5; }
        #modelStatus b { color: #f9e2af; }

        body.touch #hud { top: 8px; left: 8px; padding: 8px 12px; max-width: 250px; }
        body.touch #hud h2,
        body.touch .controls-list { display: none; }
        body.touch .score-board { font-size: 15px; margin-bottom: 6px; }
        body.touch .hp-bar { width: 150px; margin-bottom: 6px; }
        body.touch .upload-box { margin-top: 6px; padding-top: 6px; }
        body.touch .upload-btn { font-size: 11px; padding: 5px 8px; margin-bottom: 4px; }
        body.touch #modelStatus { font-size: 10px; }

        /* Tâm ngắm */
        #crosshair {
            position: absolute;
            left: 50%;
            top: 50%;
            width: 22px;
            height: 22px;
            margin: -11px 0 0 -11px;
            z-index: 6;
            pointer-events: none;
        }
        #crosshair:before, #crosshair:after {
            content: '';
            position: absolute;
            background: #cdd6f4;
        }
        #crosshair:before { left: 10px; top: 0; width: 2px; height: 22px; }
        #crosshair:after { top: 10px; left: 0; height: 2px; width: 22px; }
        #crosshair.hit:before, #crosshair.hit:after { background: #f38ba8; }

        /* Điều khiển cảm ứng */
        .stick, .tbtn, #lookZone { display: none; }
        body.touch .stick, body.touch .tbtn, body.touch #lookZone { display: block; }
        #lookZone { position: absolute; left: 40%; top: 0; right: 0; bottom: 0; z-index: 15; }
        .stick {
            position: absolute;
            left: 30px;
            bottom: 30px;
            width: 130px;
            height: 130px;
            border-radius: 50%;
            background: rgba(49, 50, 68, 0.45);
            border: 2px solid rgba(205, 214, 244, 0.25);
            z-index: 20;
        }
        .knob {
            position: absolute;
            left: 50%;
            top: 50%;
            width: 56px;
            height: 56px;
            margin: -28px 0 0 -28px;
            border-radius: 50%;
            background: rgba(243, 139, 168, 0.75);
            pointer-events: none;
        }
        .tbtn {
            position: absolute;
            border-radius: 50%;
            color: #11111b;
            font-weight: bold;
            font-size: 12px;
            text-align: center;
            z-index: 20;
        }
        .tbtn.fire { width: 80px; height: 80px; line-height: 80px; background: rgba(243, 139, 168, 0.7); }
        #btnFireR { right: 30px; bottom: 40px; }
        #btnFireL { left: 175px; bottom: 60px; width: 64px; height: 64px; line-height: 64px; }
        #btnJump { right: 130px; bottom: 30px; width: 60px; height: 60px; line-height: 60px; background: rgba(137, 180, 250, 0.6); }
        #btnReload { right: 120px; bottom: 105px; width: 56px; height: 56px; line-height: 56px; background: rgba(166, 227, 161, 0.6); font-size: 11px; }
        #ammo {
            position: absolute;
            right: 30px;
            bottom: 30px;
            z-index: 6;
            font-size: 34px;
            font-weight: bold;
            color: #cdd6f4;
            text-shadow: 0 2px 6px rgba(0, 0, 0, 0.6);
            pointer-events: none;
        }
        #ammo small { font-size: 16px; color: #bac2de; }
        #ammo.low { color: #f38ba8; }
        body.touch #ammo { top: 8px; right: 12px; bottom: auto; font-size: 22px; }
        body.touch #ammo small { font-size: 12px; }
        #btnView { right: 40px; bottom: 140px; width: 56px; height: 56px; line-height: 56px; background: rgba(249, 226, 175, 0.6); }

        #hurt {
            position: absolute;
            left: 0; top: 0; right: 0; bottom: 0;
            background: #f38ba8;
            opacity: 0;
            pointer-events: none;
            z-index: 5;
        }
        .overlay {
            display: none;
            position: absolute;
            left: 0; top: 0; right: 0; bottom: 0;
            background: rgba(17, 17, 27, 0.75);
            z-index: 30;
            text-align: center;
            padding-top: 32vh;
            cursor: pointer;
        }
        .overlay h1 { color: #f38ba8; font-size: 32px; margin-bottom: 10px; }
        .overlay p { font-size: 18px; margin-bottom: 20px; }
        #btnRestart {
            background: #a6e3a1;
            color: #11111b;
            border: none;
            font-weight: bold;
            font-size: 16px;
            padding: 12px 26px;
            border-radius: 8px;
            cursor: pointer;
        }
    </style>
</head>
<body>

    <div id="hud">
        <h2>Đấu Trường FPS 3D</h2>
        <div class="score-board">Hạ gục: <span id="score">0</span></div>
        <div class="hp-bar"><div id="hpFill"></div></div>
        <div class="controls-list">
            <div><span class="key">W</span> <span class="key">A</span> <span class="key">S</span> <span class="key">D</span> : Di chuyển — giữ <span class="key">Shift</span> : Chạy</div>
            <div><span class="key">Chuột</span> : Nhìn — giữ <span class="key">Click</span> : Bắn</div>
            <div><span class="key">Space</span> : Nhảy — <span class="key">V</span> : Đổi góc nhìn 1/3</div>
            <div><span class="key">R</span> : Nạp đạn (tự nạp khi hết)</div>
            <div><span class="key">1</span>…<span class="key">9</span> : Phát từng hoạt ảnh của mô hình</div>
            <div><span class="key">Esc</span> : Nhả chuột</div>
        </div>
        <div class="upload-box">
            <label class="upload-btn" for="modelUpload">📂 Nạp mô hình (.glb)</label>
            <input type="file" id="modelUpload" accept=".glb,.gltf">
            <button class="upload-btn alt" id="btnSample">⬇ Mẫu Soldier</button>
            <button class="upload-btn alt" id="btnFlip">↻ Quay mặt</button>
            <div id="modelStatus">Chưa nạp mô hình — đang dùng nhân vật khối.</div>
        </div>
    </div>

    <div id="crosshair"></div>
    <div id="ammo">30<small> / 30</small></div>
    <div id="hurt"></div>

    <div id="lookZone"></div>
    <div class="stick" id="stickMove"><div class="knob"></div></div>
    <div class="tbtn fire" id="btnFireL">BẮN</div>
    <div class="tbtn fire" id="btnFireR">BẮN</div>
    <div class="tbtn" id="btnJump">NHẢY</div>
    <div class="tbtn" id="btnView">👁</div>
    <div class="tbtn" id="btnReload">NẠP</div>

    <div class="overlay" id="startOverlay">
        <h1>NHẤN ĐỂ CHƠI</h1>
        <p>Chuột dùng để nhìn quanh — nhấn Esc để nhả chuột</p>
    </div>
    <div class="overlay" id="gameOver">
        <h1>THUA RỒI!</h1>
        <p>Số mục tiêu hạ gục: <span id="finalScore">0</span></p>
        <button id="btnRestart">Chơi lại</button>
    </div>

    <!-- Three.js r128 + GLTFLoader bản script thường: chạy được trên Chrome 80 -->
    <script src="https://unpkg.com/three@0.128.0/build/three.min.js"></script>
    <script src="https://unpkg.com/three@0.128.0/examples/js/loaders/GLTFLoader.js"></script>

    <script>
    (function () {
        'use strict';

        var isTouch = ('ontouchstart' in window) || navigator.maxTouchPoints > 0;
        if (isTouch) document.body.classList.add('touch');

        var EYE_HEIGHT = 1.6;
        var MODEL_HEIGHT = 1.8;
        var SAMPLE_MODEL_URL = 'https://cdn.jsdelivr.net/gh/mrdoob/three.js@r128/examples/models/gltf/Soldier.glb';

        // ==========================================
        // 1. SCENE, CAMERA & RENDERER
        // ==========================================
        var scene = new THREE.Scene();
        scene.background = new THREE.Color(0x181825);
        scene.fog = new THREE.FogExp2(0x181825, 0.03);

        var camera = new THREE.PerspectiveCamera(70, window.innerWidth / window.innerHeight, 0.05, 1000);
        camera.rotation.order = 'YXZ'; // yaw trước, pitch sau — chuẩn FPS
        scene.add(camera); // cần add để súng gắn vào camera được render

        var renderer = new THREE.WebGLRenderer({ antialias: window.devicePixelRatio < 2 });
        renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, 1.5));
        renderer.setSize(window.innerWidth, window.innerHeight);
        renderer.shadowMap.enabled = true;
        renderer.shadowMap.type = THREE.PCFSoftShadowMap;
        document.body.appendChild(renderer.domElement);

        // ==========================================
        // 2. ÁNH SÁNG & ĐẤU TRƯỜNG
        // ==========================================
        scene.add(new THREE.HemisphereLight(0xffffff, 0x444466, 0.7));

        var dirLight = new THREE.DirectionalLight(0xfff0f5, 0.9);
        dirLight.position.set(15, 25, 15);
        dirLight.castShadow = true;
        var shadowSize = isTouch ? 1024 : 2048;
        dirLight.shadow.mapSize.width = shadowSize;
        dirLight.shadow.mapSize.height = shadowSize;
        dirLight.shadow.camera.near = 0.5;
        dirLight.shadow.camera.far = 60;
        var d = 22;
        dirLight.shadow.camera.left = -d;
        dirLight.shadow.camera.right = d;
        dirLight.shadow.camera.top = d;
        dirLight.shadow.camera.bottom = -d;
        scene.add(dirLight);

        var ground = new THREE.Mesh(
            new THREE.CylinderGeometry(22, 22, 1, 64),
            new THREE.MeshStandardMaterial({ color: 0x262639, roughness: 0.8, metalness: 0.2 })
        );
        ground.position.y = -0.5;
        ground.receiveShadow = true;
        scene.add(ground);

        var gridHelper = new THREE.GridHelper(32, 32, 0xf38ba8, 0x313244);
        gridHelper.position.y = 0.01;
        scene.add(gridHelper);

        var pillars = [];
        var pillarGeo = new THREE.BoxGeometry(1.5, 5, 1.5);
        var pillarMat = new THREE.MeshStandardMaterial({ color: 0x313244, roughness: 0.5 });
        for (var i = 0; i < 8; i++) {
            var angle = (i / 8) * Math.PI * 2;
            var pillar = new THREE.Mesh(pillarGeo, pillarMat);
            pillar.position.set(Math.cos(angle) * 18, 2.5, Math.sin(angle) * 18);
            pillar.castShadow = true;
            pillar.receiveShadow = true;
            scene.add(pillar);
            pillars.push(pillar);
        }

        // ==========================================
        // 3. NHÂN VẬT NGƯỜI CHƠI
        // playerGroup: vị trí + hướng (yaw)
        // modelHolder: chứa mô hình, xoay bù hướng mặt của từng mô hình
        // ==========================================
        var playerGroup = new THREE.Group();
        scene.add(playerGroup);
        var modelHolder = new THREE.Group();
        modelHolder.rotation.y = Math.PI; // Mô hình Mixamo thường quay mặt về +Z
        playerGroup.add(modelHolder);

        // Nhân vật khối mặc định khi chưa nạp mô hình
        function makeDefaultModel() {
            var g = new THREE.Group();
            var mat = new THREE.MeshStandardMaterial({ color: 0xf38ba8, roughness: 0.3 });
            var body = new THREE.Mesh(new THREE.CylinderGeometry(0.4, 0.4, 1.0, 16), mat);
            body.position.y = 0.9;
            var head = new THREE.Mesh(new THREE.SphereGeometry(0.3, 16, 12), mat);
            head.position.y = 1.6;
            var eye = new THREE.Mesh(new THREE.BoxGeometry(0.4, 0.08, 0.1), new THREE.MeshBasicMaterial({ color: 0x11111b }));
            eye.position.set(0, 1.65, 0.27);
            g.add(body, head, eye);
            g.traverse(function (o) { if (o.isMesh) o.castShadow = true; });
            return g;
        }
        var currentModel = makeDefaultModel();
        modelHolder.add(currentModel);

        // ==========================================
        // 4. BỘ ĐIỀU KHIỂN HÀNH ĐỘNG NHÂN VẬT (ANIMATION)
        // Tự dò clip theo tên: Idle / Walk / Run / Jump / Shoot / Hit / Death
        // ==========================================
        var STATE_PATTERNS = {
            idle:  /idle|stand|breath/i,
            walk:  /walk/i,
            run:   /run|sprint|jog/i,
            jump:  /jump/i,
            shoot: /shoot|fire|attack|aim|recoil/i,
            reload:/reload/i,
            hit:   /hit|damage|react|hurt/i,
            death: /death|die|dead/i
        };

        function CharacterAnimator(model, clips) {
            var self = this;
            this.mixer = new THREE.AnimationMixer(model);
            this.clips = clips.filter(function (c) { return !/t-?pose/i.test(c.name); });
            this.actions = {};
            this.current = null;
            this.base = 'idle';     // trạng thái nền: idle / walk / run
            this.oneShot = false;   // đang phát hành động 1 lần (nhảy, bắn, trúng đòn...)
            this.locked = false;    // khóa sau khi chết

            Object.keys(STATE_PATTERNS).forEach(function (state) {
                for (var i = 0; i < self.clips.length; i++) {
                    if (STATE_PATTERNS[state].test(self.clips[i].name)) {
                        self.actions[state] = self.mixer.clipAction(self.clips[i]);
                        break;
                    }
                }
            });
            // Thiếu clip thì dùng clip gần giống
            if (!this.actions.idle && this.clips.length) this.actions.idle = this.mixer.clipAction(this.clips[0]);
            if (!this.actions.walk) this.actions.walk = this.actions.run || this.actions.idle;
            if (!this.actions.run) this.actions.run = this.actions.walk;

            // Hành động 1 lần kết thúc -> quay lại trạng thái nền
            this.mixer.addEventListener('finished', function (e) {
                if (self.oneShot && e.action === self.current && !self.locked) {
                    self.oneShot = false;
                    self.fadeTo(self.actions[self.base], false);
                }
            });

            this.fadeTo(this.actions.idle, false);
        }

        CharacterAnimator.prototype.fadeTo = function (action, once) {
            if (!action) return;
            if (action === this.current) {
                if (once) action.reset().play(); // phát lại từ đầu
                return;
            }
            action.reset();
            action.setLoop(once ? THREE.LoopOnce : THREE.LoopRepeat, Infinity);
            action.clampWhenFinished = !!once;
            action.fadeIn(0.2).play();
            if (this.current) this.current.fadeOut(0.2);
            this.current = action;
        };

        // Gọi mỗi khung hình: 'idle' | 'walk' | 'run'
        CharacterAnimator.prototype.setBase = function (state) {
            this.base = state;
            if (!this.oneShot && !this.locked) this.fadeTo(this.actions[state], false);
        };

        // Phát 1 lần: tên trạng thái ('jump', 'shoot'...) hoặc chỉ số clip (0, 1, 2...)
        CharacterAnimator.prototype.playOnce = function (stateOrIndex) {
            if (this.locked) return;
            var action = typeof stateOrIndex === 'number'
                ? (this.clips[stateOrIndex] && this.mixer.clipAction(this.clips[stateOrIndex]))
                : this.actions[stateOrIndex];
            if (!action) return;
            if (stateOrIndex === 'shoot' && this.oneShot && action === this.current && action.isRunning()) return;
            this.oneShot = true;
            this.fadeTo(action, true);
        };

        CharacterAnimator.prototype.die = function () {
            this.playOnce('death');
            this.locked = true;
        };

        CharacterAnimator.prototype.revive = function () {
            this.locked = false;
            this.oneShot = false;
            this.fadeTo(this.actions.idle, false);
        };

        CharacterAnimator.prototype.update = function (dt) {
            this.mixer.update(dt);
        };

        var animator = null; // null khi đang dùng nhân vật khối (không có hoạt ảnh)

        // ==========================================
        // 5. NẠP MÔ HÌNH glTF / GLB
        // ==========================================
        var gltfLoader = new THREE.GLTFLoader();
        var statusEl = document.getElementById('modelStatus');

        function loadCharacterModel(url, label) {
            statusEl.textContent = 'Đang tải ' + label + '...';
            gltfLoader.load(url, function (gltf) {
                var model = gltf.scene;
                model.traverse(function (o) {
                    if (o.isMesh) {
                        // Hiển thị màu ảnh texture nguyên bản, khớp với màu của đấu trường
                        if (o.material && o.material.map) {
                            o.material.map.encoding = THREE.LinearEncoding;
                            o.material.needsUpdate = true;
                        }
                        o.castShadow = true;
                        o.frustumCulled = false; // mesh có xương hay bị cắt nhầm khi chuyển động
                    }
                });

                // Tự co giãn về chiều cao chuẩn & đặt chân chạm đất
                var box = new THREE.Box3().setFromObject(model);
                var h = box.max.y - box.min.y;
                if (h > 0) model.scale.multiplyScalar(MODEL_HEIGHT / h);
                box.setFromObject(model);
                var center = box.getCenter(new THREE.Vector3());
                model.position.x -= center.x;
                model.position.z -= center.z;
                model.position.y -= box.min.y;

                modelHolder.remove(currentModel);
                currentModel = model;
                modelHolder.add(model);
                modelHolder.visible = viewMode === 'tps';

                animator = new CharacterAnimator(model, gltf.animations);
                showModelInfo(label);
            }, undefined, function (err) {
                statusEl.textContent = 'Lỗi tải mô hình: ' + (err && err.message ? err.message : 'không đọc được file');
            });
        }

        function showModelInfo(label) {
            var html = 'Mô hình: <b>' + label + '</b><br>';
            if (!animator.clips.length) {
                statusEl.innerHTML = html + 'Không có hoạt ảnh.';
                return;
            }
            html += 'Hoạt ảnh: ' + animator.clips.slice(0, 9).map(function (c, i) {
                return (i + 1) + '.' + c.name;
            }).join(', ') + '<br>Đã nhận: ';
            html += Object.keys(STATE_PATTERNS).filter(function (s) {
                return animator.actions[s];
            }).join(', ');
            statusEl.innerHTML = html;
        }

        document.getElementById('modelUpload').addEventListener('change', function (e) {
            var file = e.target.files[0];
            if (file) loadCharacterModel(URL.createObjectURL(file), file.name);
            e.target.value = '';
        });
        document.getElementById('btnSample').addEventListener('click', function () {
            loadCharacterModel(SAMPLE_MODEL_URL, 'Soldier.glb');
        });
        document.getElementById('btnFlip').addEventListener('click', function () {
            modelHolder.rotation.y += Math.PI;
        });

        // ==========================================
        // 6. SÚNG GÓC NHÌN THỨ NHẤT (gắn vào camera)
        // ==========================================
        var gunMat = new THREE.MeshStandardMaterial({ color: 0x45475a, metalness: 0.6, roughness: 0.4 });
        var viewGun = new THREE.Group();
        var gunBody = new THREE.Mesh(new THREE.BoxGeometry(0.1, 0.14, 0.5), gunMat);
        var gunGrip = new THREE.Mesh(new THREE.BoxGeometry(0.08, 0.16, 0.1), gunMat);
        gunGrip.position.set(0, -0.12, 0.12);
        var gunBarrel = new THREE.Mesh(new THREE.CylinderGeometry(0.025, 0.025, 0.25, 8), gunMat);
        gunBarrel.rotation.x = Math.PI / 2;
        gunBarrel.position.z = -0.35;
        viewGun.add(gunBody, gunGrip, gunBarrel);
        var GUN_REST = new THREE.Vector3(0.2, -0.2, -0.55);
        viewGun.position.copy(GUN_REST);
        viewGun.scale.setScalar(0.55);
        camera.add(viewGun);

        var flashMat = new THREE.MeshBasicMaterial({ color: 0xf9e2af, transparent: true, opacity: 0 });
        var muzzleFlash = new THREE.Mesh(new THREE.SphereGeometry(0.07, 8, 6), flashMat);
        muzzleFlash.position.z = -0.5;
        viewGun.add(muzzleFlash);

        // Vệt đạn
        var tracerGeo = new THREE.BufferGeometry();
        tracerGeo.setAttribute('position', new THREE.BufferAttribute(new Float32Array(6), 3));
        var tracerMat = new THREE.LineBasicMaterial({ color: 0xf9e2af, transparent: true, opacity: 0 });
        var tracer = new THREE.Line(tracerGeo, tracerMat);
        tracer.frustumCulled = false;
        scene.add(tracer);

        // ==========================================
        // 7. QUÁI VẬT
        // ==========================================
        var enemies = [];
        var particles = [];
        var score = 0;
        var hp = 100;
        var gameOver = false;
        var scoreEl = document.getElementById('score');
        var hpFill = document.getElementById('hpFill');
        var hurtEl = document.getElementById('hurt');
        var crosshairEl = document.getElementById('crosshair');
        var hurtAlpha = 0;
        var hitMarkerTime = 0;

        var enemyGeo = new THREE.OctahedronGeometry(0.75, 0);

        function spawnEnemy() {
            var mat = new THREE.MeshStandardMaterial({ color: 0x89b4fa, emissive: 0x1e3a8a, roughness: 0.2, metalness: 0.7 });
            var enemy = new THREE.Mesh(enemyGeo, mat);
            var a, x, z, tries = 0;
            do {
                a = Math.random() * Math.PI * 2;
                x = Math.cos(a) * 16;
                z = Math.sin(a) * 16;
                tries++;
            } while (tries < 10 && Math.hypot(x - playerGroup.position.x, z - playerGroup.position.z) < 8);
            enemy.position.set(x, 1.2, z);
            enemy.castShadow = true;
            scene.add(enemy);
            enemies.push({ mesh: enemy, floatOffset: Math.random() * Math.PI * 2, hitFlash: 0, hp: 3 });
        }

        var pGeo = new THREE.BoxGeometry(0.15, 0.15, 0.15);
        function createExplosion(pos, color, count) {
            var pMat = new THREE.MeshBasicMaterial({ color: color });
            for (var i = 0; i < count; i++) {
                var p = new THREE.Mesh(pGeo, pMat);
                p.position.copy(pos);
                scene.add(p);
                particles.push({
                    mesh: p,
                    vel: new THREE.Vector3((Math.random() - 0.5) * 18, Math.random() * 14 + 4, (Math.random() - 0.5) * 18),
                    life: 0.5
                });
            }
        }

        function killEnemy(index) {
            var e = enemies[index];
            createExplosion(e.mesh.position, 0x89b4fa, 12);
            scene.remove(e.mesh);
            e.mesh.material.dispose();
            enemies.splice(index, 1);
        }

        // ==========================================
        // 8. ĐIỀU KHIỂN: BÀN PHÍM, CHUỘT (Pointer Lock), CẢM ỨNG
        // ==========================================
        var keys = {};
        var player = {
            velY: 0,
            isGrounded: true,
            yaw: 0,
            pitch: 0,
            fireCooldown: 0,
            bobTime: 0,
            ammo: 30,
            reloadTimer: 0
        };
        var MAG_SIZE = 30;
        var RELOAD_TIME = 1.5; // giây
        var ammoEl = document.getElementById('ammo');

        function updateAmmoUI() {
            if (player.reloadTimer > 0) {
                ammoEl.innerHTML = 'Đang nạp...';
                ammoEl.className = '';
                return;
            }
            ammoEl.innerHTML = player.ammo + '<small> / ' + MAG_SIZE + '</small>';
            ammoEl.className = player.ammo <= MAG_SIZE * 0.2 ? 'low' : '';
        }

        function startReload() {
            if (player.reloadTimer > 0 || player.ammo === MAG_SIZE || gameOver) return;
            player.reloadTimer = RELOAD_TIME;
            updateAmmoUI();
            if (animator) animator.playOnce('reload');
        }
        var viewMode = 'fps'; // 'fps' | 'tps'
        var touchMove = { x: 0, y: 0 };
        var firing = { mouse: false, touch: 0 };
        var canvas = renderer.domElement;
        var startOverlay = document.getElementById('startOverlay');
        var pointerLocked = false;

        function setViewMode(mode) {
            viewMode = mode;
            modelHolder.visible = mode === 'tps';
            viewGun.visible = mode === 'fps';
        }
        setViewMode('fps');

        function look(dx, dy) {
            player.yaw -= dx;
            player.pitch = Math.max(-1.45, Math.min(1.45, player.pitch - dy));
        }

        window.addEventListener('keydown', function (e) {
            keys[e.code] = true;
            if (e.code === 'Space') jump();
            if (e.code === 'KeyR') startReload();
            if (e.code === 'KeyV') setViewMode(viewMode === 'fps' ? 'tps' : 'fps');
            // Phím 1..9: phát thử hoạt ảnh thứ n
            var m = /^Digit([1-9])$/.exec(e.code);
            if (m && animator) animator.playOnce(parseInt(m[1], 10) - 1);
        });
        window.addEventListener('keyup', function (e) { keys[e.code] = false; });

        if (!isTouch) {
            startOverlay.style.display = 'block';
            startOverlay.addEventListener('click', function () { canvas.requestPointerLock(); });
            canvas.addEventListener('click', function () { if (!pointerLocked && !gameOver) canvas.requestPointerLock(); });
            document.addEventListener('pointerlockchange', function () {
                pointerLocked = document.pointerLockElement === canvas;
                startOverlay.style.display = (pointerLocked || gameOver) ? 'none' : 'block';
                if (!pointerLocked) firing.mouse = false;
            });
            document.addEventListener('mousemove', function (e) {
                if (!pointerLocked) return;
                // Chrome cũ đôi khi trả về cú nhảy rất lớn -> bỏ qua
                if (Math.abs(e.movementX) > 300 || Math.abs(e.movementY) > 300) return;
                look(e.movementX * 0.0022, e.movementY * 0.0022);
            });
            document.addEventListener('mousedown', function (e) { if (pointerLocked && e.button === 0) firing.mouse = true; });
            document.addEventListener('mouseup', function (e) { if (e.button === 0) firing.mouse = false; });
        }

        // Joystick di chuyển
        (function () {
            var zone = document.getElementById('stickMove');
            var knob = zone.querySelector('.knob');
            var pid = null, cx = 0, cy = 0, R = 50;
            function move(e) {
                var dx = e.clientX - cx, dy = e.clientY - cy;
                var len = Math.hypot(dx, dy);
                if (len > R) { dx *= R / len; dy *= R / len; }
                knob.style.transform = 'translate(' + dx + 'px,' + dy + 'px)';
                touchMove.x = dx / R;
                touchMove.y = dy / R;
            }
            function end(e) {
                if (e.pointerId !== pid) return;
                pid = null;
                knob.style.transform = '';
                touchMove.x = touchMove.y = 0;
            }
            zone.addEventListener('pointerdown', function (e) {
                if (pid !== null) return;
                pid = e.pointerId;
                var r = zone.getBoundingClientRect();
                cx = r.left + r.width / 2;
                cy = r.top + r.height / 2;
                move(e);
                e.preventDefault();
            });
            window.addEventListener('pointermove', function (e) { if (e.pointerId === pid) move(e); });
            window.addEventListener('pointerup', end);
            window.addEventListener('pointercancel', end);
        })();

        // Vuốt nửa phải màn hình để nhìn
        (function () {
            var zone = document.getElementById('lookZone');
            var pid = null, lx = 0, ly = 0;
            zone.addEventListener('pointerdown', function (e) {
                if (pid !== null) return;
                pid = e.pointerId; lx = e.clientX; ly = e.clientY;
                e.preventDefault();
            });
            window.addEventListener('pointermove', function (e) {
                if (e.pointerId !== pid) return;
                look((e.clientX - lx) * 0.006, (e.clientY - ly) * 0.006);
                lx = e.clientX; ly = e.clientY;
            });
            function end(e) { if (e.pointerId === pid) pid = null; }
            window.addEventListener('pointerup', end);
            window.addEventListener('pointercancel', end);
        })();

        // Nút bắn (giữ để bắn liên tục), nhảy, đổi góc nhìn
        ['btnFireL', 'btnFireR'].forEach(function (id) {
            var el = document.getElementById(id);
            var held = false;
            el.addEventListener('pointerdown', function (e) { e.preventDefault(); if (!held) { held = true; firing.touch++; } });
            function up() { if (held) { held = false; firing.touch--; } }
            el.addEventListener('pointerup', up);
            el.addEventListener('pointercancel', up);
            el.addEventListener('pointerleave', up);
        });
        document.getElementById('btnJump').addEventListener('pointerdown', function (e) { e.preventDefault(); jump(); });
        document.getElementById('btnReload').addEventListener('pointerdown', function (e) { e.preventDefault(); startReload(); });
        document.getElementById('btnView').addEventListener('pointerdown', function (e) {
            e.preventDefault();
            setViewMode(viewMode === 'fps' ? 'tps' : 'fps');
        });

        // ==========================================
        // 9. HÀNH ĐỘNG: NHẢY & BẮN
        // ==========================================
        function jump() {
            if (!player.isGrounded || gameOver) return;
            player.velY = 7;
            player.isGrounded = false;
            if (animator) animator.playOnce('jump');
        }

        var raycaster = new THREE.Raycaster();
        var CENTER = new THREE.Vector2(0, 0);
        var tmpVec = new THREE.Vector3();

        function shoot() {
            if (player.fireCooldown > 0 || gameOver || player.reloadTimer > 0) return;
            if (player.ammo <= 0) { startReload(); return; } // hết đạn -> tự nạp
            player.fireCooldown = 0.13;
            player.ammo--;
            updateAmmoUI();

            // Bắn tức thời (hitscan) từ tâm màn hình
            raycaster.setFromCamera(CENTER, camera);
            var targets = pillars.concat(enemies.map(function (e) { return e.mesh; }));
            var hits = raycaster.intersectObjects(targets, false);
            var endPoint = hits.length ? hits[0].point : raycaster.ray.at(60, new THREE.Vector3());

            if (hits.length) {
                for (var i = 0; i < enemies.length; i++) {
                    if (enemies[i].mesh === hits[0].object) {
                        enemies[i].hp--;
                        enemies[i].hitFlash = 0.07;
                        hitMarkerTime = 0.12;
                        if (enemies[i].hp <= 0) {
                            killEnemy(i);
                            score++;
                            scoreEl.textContent = score;
                        }
                        break;
                    }
                }
                createExplosion(endPoint, 0xf9e2af, 3);
            }

            // Vệt đạn từ đầu nòng (FPS) hoặc từ ngực nhân vật (TPS)
            var start = viewMode === 'fps'
                ? muzzleFlash.getWorldPosition(tmpVec)
                : tmpVec.copy(playerGroup.position).setY(playerGroup.position.y + 1.3);
            var arr = tracerGeo.attributes.position.array;
            arr[0] = start.x; arr[1] = start.y; arr[2] = start.z;
            arr[3] = endPoint.x; arr[4] = endPoint.y; arr[5] = endPoint.z;
            tracerGeo.attributes.position.needsUpdate = true;
            tracerMat.opacity = 0.9;

            flashMat.opacity = 1;
            viewGun.position.z = GUN_REST.z + 0.08; // giật súng
            player.pitch = Math.min(1.45, player.pitch + 0.008);
            if (animator) animator.playOnce('shoot');
        }

        function damagePlayer(amount) {
            hp = Math.max(0, hp - amount);
            hpFill.style.width = hp + '%';
            hpFill.style.background = hp > 50 ? '#a6e3a1' : (hp > 25 ? '#f9e2af' : '#f38ba8');
            hurtAlpha = 0.45;
            if (hp <= 0) {
                gameOver = true;
                if (animator) animator.die();
                setViewMode('tps'); // chuyển góc nhìn thứ ba để thấy hoạt ảnh ngã
                if (document.exitPointerLock) document.exitPointerLock();
                document.getElementById('finalScore').textContent = score;
                document.getElementById('gameOver').style.display = 'block';
            } else if (animator) {
                animator.playOnce('hit');
            }
        }

        document.getElementById('btnRestart').addEventListener('click', function (e) {
            e.stopPropagation();
            while (enemies.length) killEnemy(0);
            score = 0;
            hp = 100;
            scoreEl.textContent = '0';
            hpFill.style.width = '100%';
            hpFill.style.background = '#a6e3a1';
            playerGroup.position.set(0, 0, 0);
            player.velY = 0;
            player.isGrounded = true;
            player.ammo = MAG_SIZE;
            player.reloadTimer = 0;
            updateAmmoUI();
            gameOver = false;
            setViewMode('fps');
            if (animator) animator.revive();
            document.getElementById('gameOver').style.display = 'none';
            for (var i = 0; i < 5; i++) spawnEnemy();
            if (!isTouch) canvas.requestPointerLock();
        });

        // ==========================================
        // 10. VÒNG LẶP CHÍNH (dt tính bằng giây)
        // ==========================================
        var clock = new THREE.Clock();
        var spawnTimer = 0;
        var UP = new THREE.Vector3(0, 1, 0);
        var TPS_OFFSET = new THREE.Vector3(0.6, 0.3, 3.2); // vai phải, phía sau
        var camOffset = new THREE.Vector3();

        for (var s = 0; s < 5; s++) spawnEnemy();

        function animate() {
            requestAnimationFrame(animate);
            var dt = Math.min(clock.getDelta(), 0.05);

            if (player.fireCooldown > 0) player.fireCooldown -= dt;

            // --- Nạp đạn ---
            var reloadDip = 0;
            if (player.reloadTimer > 0) {
                player.reloadTimer -= dt;
                // Hạ súng xuống rồi đưa lên (0 -> 1 -> 0)
                reloadDip = Math.sin((1 - player.reloadTimer / RELOAD_TIME) * Math.PI);
                if (player.reloadTimer <= 0) {
                    player.reloadTimer = 0;
                    player.ammo = MAG_SIZE;
                    updateAmmoUI();
                }
            }
            viewGun.rotation.x = -reloadDip * 0.9;

            // --- Di chuyển theo hướng nhìn (yaw) ---
            var moveX = touchMove.x, moveZ = touchMove.y;
            if (keys['KeyW'] || keys['ArrowUp']) moveZ -= 1;
            if (keys['KeyS'] || keys['ArrowDown']) moveZ += 1;
            if (keys['KeyA'] || keys['ArrowLeft']) moveX -= 1;
            if (keys['KeyD'] || keys['ArrowRight']) moveX += 1;

            var moveLen = Math.min(Math.hypot(moveX, moveZ), 1);
            var moving = !gameOver && moveLen > 0.15;
            // Cảm ứng: đẩy joystick hết cỡ = chạy
            var isRunning = moving && (keys['ShiftLeft'] || keys['ShiftRight'] || (isTouch && moveLen > 0.9 && moveZ < 0));
            var speed = isRunning ? 7 : 4;

            if (moving) {
                tmpVec.set(moveX, 0, moveZ).normalize().applyAxisAngle(UP, player.yaw);
                playerGroup.position.x += tmpVec.x * speed * moveLen * dt;
                playerGroup.position.z += tmpVec.z * speed * moveLen * dt;
                player.bobTime += dt * (isRunning ? 14 : 9);
            }

            // Chặn trong đấu trường
            var distFromCenter = Math.hypot(playerGroup.position.x, playerGroup.position.z);
            if (distFromCenter > 19.5) {
                playerGroup.position.x *= 19.5 / distFromCenter;
                playerGroup.position.z *= 19.5 / distFromCenter;
            }
            // Không đi xuyên cột
            pillars.forEach(function (p) {
                var dx = playerGroup.position.x - p.position.x;
                var dz = playerGroup.position.z - p.position.z;
                var dd = Math.hypot(dx, dz);
                if (dd < 1.3 && dd > 0) {
                    playerGroup.position.x = p.position.x + dx / dd * 1.3;
                    playerGroup.position.z = p.position.z + dz / dd * 1.3;
                }
            });

            // --- Trọng lực ---
            if (!player.isGrounded) {
                playerGroup.position.y += player.velY * dt;
                player.velY -= 20 * dt;
                if (playerGroup.position.y <= 0) {
                    playerGroup.position.y = 0;
                    player.velY = 0;
                    player.isGrounded = true;
                }
            }

            playerGroup.rotation.y = player.yaw;

            // --- Hành động nhân vật ---
            if (animator) {
                animator.setBase(moving ? (isRunning ? 'run' : 'walk') : 'idle');
                animator.update(dt);
            }

            // --- Bắn ---
            if (firing.mouse || firing.touch > 0 || (keys['KeyJ'] && !gameOver)) shoot();
            flashMat.opacity = Math.max(0, flashMat.opacity - dt * 14);
            tracerMat.opacity = Math.max(0, tracerMat.opacity - dt * 8);
            viewGun.position.z += (GUN_REST.z - viewGun.position.z) * Math.min(dt * 15, 1);
            // Súng nhún theo bước chân
            var bobAmt = moving && player.isGrounded ? 1 : 0;
            viewGun.position.x = GUN_REST.x + Math.cos(player.bobTime * 0.5) * 0.012 * bobAmt;
            viewGun.position.y = GUN_REST.y + Math.abs(Math.sin(player.bobTime * 0.5)) * 0.015 * bobAmt - reloadDip * 0.15;

            if (hitMarkerTime > 0) {
                hitMarkerTime -= dt;
                crosshairEl.className = hitMarkerTime > 0 ? 'hit' : '';
            }

            // --- Sinh quái ---
            var maxEnemies = Math.min(5 + Math.floor(score / 5), 14);
            spawnTimer -= dt;
            if (!gameOver && enemies.length < maxEnemies && spawnTimer <= 0) {
                spawnEnemy();
                spawnTimer = Math.max(0.4, 1.2 - score * 0.02);
            }

            // --- Quái đuổi theo ---
            var enemySpeed = Math.min(2.2 + score * 0.05, 5.5);
            for (var ei = enemies.length - 1; ei >= 0; ei--) {
                var en = enemies[ei];
                en.floatOffset += dt * 2.4;
                en.mesh.position.y = 1.2 + Math.sin(en.floatOffset) * 0.3;
                en.mesh.rotation.y += dt * 1.2;
                en.mesh.rotation.x += dt * 0.6;

                if (en.hitFlash > 0) {
                    en.hitFlash -= dt;
                    en.mesh.material.emissive.setHex(en.hitFlash > 0 ? 0xffffff : 0x1e3a8a);
                }

                if (!gameOver) {
                    var dx = playerGroup.position.x - en.mesh.position.x;
                    var dz = playerGroup.position.z - en.mesh.position.z;
                    var dist = Math.hypot(dx, dz);
                    if (dist < 1.0) {
                        killEnemy(ei);
                        damagePlayer(20);
                        continue;
                    }
                    en.mesh.position.x += (dx / dist) * enemySpeed * dt;
                    en.mesh.position.z += (dz / dist) * enemySpeed * dt;
                }
            }

            // --- Hạt ---
            for (var pi = particles.length - 1; pi >= 0; pi--) {
                var p = particles[pi];
                p.mesh.position.addScaledVector(p.vel, dt);
                p.vel.y -= 40 * dt;
                p.life -= dt;
                if (p.life <= 0) {
                    scene.remove(p.mesh);
                    particles.splice(pi, 1);
                }
            }

            if (hurtAlpha > 0) {
                hurtAlpha = Math.max(0, hurtAlpha - dt * 1.8);
                hurtEl.style.opacity = hurtAlpha;
            }

            // --- Camera ---
            camera.rotation.y = player.yaw;
            camera.rotation.x = player.pitch;
            if (viewMode === 'fps') {
                var bobY = moving && player.isGrounded ? Math.sin(player.bobTime) * 0.04 : 0;
                camera.position.set(playerGroup.position.x, playerGroup.position.y + EYE_HEIGHT + bobY, playerGroup.position.z);
            } else {
                // Góc nhìn thứ ba qua vai: lùi camera theo hướng nhìn
                camOffset.copy(TPS_OFFSET).applyEuler(camera.rotation);
                camera.position.set(playerGroup.position.x, playerGroup.position.y + EYE_HEIGHT, playerGroup.position.z).add(camOffset);
                if (camera.position.y < 0.3) camera.position.y = 0.3;
            }

            renderer.render(scene, camera);
        }

        window.addEventListener('resize', function () {
            camera.aspect = window.innerWidth / window.innerHeight;
            camera.updateProjectionMatrix();
            renderer.setSize(window.innerWidth, window.innerHeight);
        });

        animate();
    })();
    </script>
</body>
</html>