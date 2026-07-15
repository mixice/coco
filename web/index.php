<?php include("head.php") ?>

<section class="element">
    <a class="element-logo">coco</a>
    <a class="ico ico-menu element-menu" pop="menu"></a>
    <a class="btn btn-empty element-download">download</a>
    <a class="element-name">eva</a>
</section>

<div class="home">
    <div class="tilt center anime-fade-in">
        <div class="tilt-layer" style="--z: 0"><img src="images/home/1.jpg"></div>
        <div class="tilt-layer" style="--z: 25"><img src="images/home/2.png"></div>
        <div class="tilt-layer" style="--z: 50"><img src="images/home/3.png"></div>
        <div class="tilt-layer" style="--z: 75"><img src="images/home/4.png"><span><img id="eye" src="images/home/eye.png"></span></div>
        <aside>
            <span>eternal</span>
            <span>virtual</span>
            <span>assistant</span>
        </aside>
    </div>
</div>

<pop pop="menu" right>
    <pop-sider>
        <pop-cont class="menu">
            <a>home</a>
            <a>Feature</a>
            <a>character community</a>
            <a>Price</a>
        </pop-cont>
    </pop-sider>
</pop>

<script type="module">
    const wrap = document.querySelector('.tilt')
    const layers = document.querySelectorAll('.tilt-layer')
    let active = false
    wrap.addEventListener('mousemove', e => {
        const { left, top, width, height } = wrap.getBoundingClientRect()
        const x = (e.clientX - left) / width - .5
        const y = (e.clientY - top) / height - .5
        if (!active) { active = true; layers.forEach(el => el.style.transition = 'none') }
        layers.forEach(el => {
            const d = parseFloat(el.style.getPropertyValue('--z')) || 0
            el.style.transform = `translate(${x * d * .5}px, ${y * d * .5}px)`
        })
    })
    wrap.addEventListener('mouseleave', () => {
        active = false
        layers.forEach(el => { el.style.transition = ''; el.style.transform = '' })
    })

    const eye = document.querySelector('#eye')
    const blink = () => {
        eye.style.opacity = 1
        setTimeout(() => eye.style.opacity = 0, 200)
        setTimeout(blink, 1000 + Math.random() * 4000)
    }
    eye.style.opacity = 0
    setTimeout(blink, 1000)
</script>

<?php include("foot.php") ?>
