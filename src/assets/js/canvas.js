(function () {
    var canvas = document.getElementById("mainCanvas");
    if (!canvas) return;
    var ctx = canvas.getContext("2d");
    var W = canvas.width;
    var H = canvas.height;
    var particles = [];
    for (var i = 0; i < 45; i++) {
        particles.push({
            x: Math.random() * W,
            y: Math.random() * H,
            r: Math.random() * 3 + 1,
            dx: (Math.random() - 0.5) * 1.4,
            dy: (Math.random() - 0.5) * 1.4,
            color: Math.random() > 0.5 ? "rgba(200,16,46,0.8)" : "rgba(100,120,200,0.7)"
        });
    }
    function animate() {
        ctx.clearRect(0, 0, W, H);
        var bg = ctx.createLinearGradient(0, 0, W, H);
        bg.addColorStop(0, "#0f0f1a");
        bg.addColorStop(1, "#1a0a12");
        ctx.fillStyle = bg;
        ctx.fillRect(0, 0, W, H);
        ctx.font = "bold 18px serif";
        ctx.fillStyle = "rgba(255,255,255,0.06)";
        ctx.textAlign = "center";
        ctx.fillText("UAIC - Facultatea de Informatica", W / 2, H / 2 + 6);
        particles.forEach(function (p, i) {
            p.x += p.dx;
            p.y += p.dy;
            if (p.x < 0 || p.x > W) p.dx *= -1;
            if (p.y < 0 || p.y > H) p.dy *= -1;
            ctx.beginPath();
            ctx.arc(p.x, p.y, p.r, 0, Math.PI * 2);
            ctx.fillStyle = p.color;
            ctx.fill();
            for (var j = i + 1; j < particles.length; j++) {
                var q = particles[j];
                var dist = Math.hypot(p.x - q.x, p.y - q.y);
                if (dist < 75) {
                    ctx.beginPath();
                    ctx.moveTo(p.x, p.y);
                    ctx.lineTo(q.x, q.y);
                    ctx.strokeStyle = "rgba(200,16,46," + (0.35 * (1 - dist / 75)) + ")";
                    ctx.lineWidth = 0.5;
                    ctx.stroke();
                }
            }
        });
        requestAnimationFrame(animate);
    }
    animate();
})();

function drawMedia() {
    var canvas = document.getElementById("mediaCanvas");
    if (!canvas) return;
    var ctx = canvas.getContext("2d");
    var W = canvas.width;
    var H = canvas.height;
    ctx.clearRect(0, 0, W, H);
    var bg = ctx.createLinearGradient(0, 0, W, 0);
    bg.addColorStop(0, "#1a1a2e");
    bg.addColorStop(1, "#c8102e");
    ctx.fillStyle = bg;
    ctx.fillRect(0, 0, W, H);
    for (var i = 5; i > 0; i--) {
        ctx.beginPath();
        ctx.arc(W / 2, H / 2, i * 22, 0, Math.PI * 2);
        ctx.fillStyle = "rgba(255,255,255," + (0.04 * i) + ")";
        ctx.fill();
    }
    ctx.save();
    ctx.translate(W / 2, H / 2);
    ctx.beginPath();
    for (var i = 0; i < 5; i++) {
        var angle = (i * 4 * Math.PI / 5) - Math.PI / 2;
        var x = Math.cos(angle) * 45;
        var y = Math.sin(angle) * 45;
        if (i === 0) ctx.moveTo(x, y);
        else ctx.lineTo(x, y);
    }
    ctx.closePath();
    ctx.fillStyle = "rgba(255,255,255,0.88)";
    ctx.fill();
    ctx.restore();
    ctx.font = "bold 13px sans-serif";
    ctx.fillStyle = "rgba(255,255,255,0.65)";
    ctx.textAlign = "center";
    ctx.fillText("Canvas - " + new Date().toLocaleTimeString(), W / 2, H - 12);
}

document.addEventListener("DOMContentLoaded", function () {
    if (document.getElementById("mediaCanvas")) {
        drawMedia();
    }
    var imgUpload = document.getElementById("imgUpload");
    if (imgUpload) {
        imgUpload.addEventListener("change", function () {
            var preview = document.getElementById("imgPreview");
            if (!preview) return;
            preview.innerHTML = "";
            if (this.files && this.files[0]) {
                var img = document.createElement("img");
                img.src = URL.createObjectURL(this.files[0]);
                img.style.height = "80px";
                img.className = "rounded";
                preview.appendChild(img);
            }
        });
    }
    console.log("canvas.js loaded");
});
