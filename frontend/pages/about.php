<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

$prefix = KIDSTORE_FRONT_URL_PREFIX;
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>About Us - Little Stars</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="<?php echo $prefix; ?>assets/styles.css" rel="stylesheet">
    <style>
        .about-hero {
            background: linear-gradient(135deg, #ff9a9e 0%, #fad0c4 100%);
            color: #ffffff;
            padding: 90px 0 60px;
            position: relative;
            overflow: hidden;
        }

        .about-hero::before {
            content: '';
            position: absolute;
            top: -120px;
            right: -160px;
            width: 320px;
            height: 320px;
            background: rgba(255, 255, 255, 0.18);
            border-radius: 50%;
        }

        .about-hero::after {
            content: '';
            position: absolute;
            bottom: -140px;
            left: -100px;
            width: 260px;
            height: 260px;
            background: rgba(255, 255, 255, 0.12);
            border-radius: 50%;
        }

        .hero-grid {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 48px;
            flex-wrap: wrap;
            position: relative;
            z-index: 1;
        }

        .hero-copy {
            flex: 1 1 320px;
            max-width: 560px;
        }

        .hero-eyebrow {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            text-transform: uppercase;
            letter-spacing: 2px;
            font-size: 0.75rem;
            font-weight: 700;
            background: rgba(255, 255, 255, 0.18);
            padding: 6px 12px;
            border-radius: 999px;
            margin-bottom: 18px;
        }

        .hero-copy h1 {
            font-size: 3rem;
            line-height: 1.15;
            margin-bottom: 16px;
        }

        .hero-copy p {
            font-size: 1.15rem;
            line-height: 1.7;
            margin-bottom: 28px;
        }

        .hero-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 16px;
        }

        .about-cta-button {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 14px 26px;
            border-radius: 999px;
            font-weight: 600;
            text-decoration: none;
            transition: transform 0.3s ease, box-shadow 0.3s ease, background 0.3s ease;
        }

        .about-cta-button.primary {
            background: #ffffff;
            color: #ff6b6b;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.12);
        }

        .about-cta-button.primary:hover {
            transform: translateY(-3px);
            box-shadow: 0 18px 38px rgba(0, 0, 0, 0.18);
        }

        .about-cta-button.secondary {
            background: rgba(255, 255, 255, 0.18);
            color: #ffffff;
            border: 1px solid rgba(255, 255, 255, 0.4);
        }

        .about-cta-button.secondary:hover {
            transform: translateY(-3px);
            background: rgba(255, 255, 255, 0.28);
        }

        .hero-stats {
            display: flex;
            flex-wrap: wrap;
            gap: 18px;
            margin-top: 36px;
        }

        .hero-stat {
            background: rgba(255, 255, 255, 0.18);
            border-radius: 18px;
            padding: 18px 22px;
            min-width: 150px;
            text-align: left;
            box-shadow: 0 8px 24px rgba(0, 0, 0, 0.08);
        }

        .hero-stat strong {
            display: block;
            font-size: 1.6rem;
            font-weight: 700;
        }

        .hero-stat span {
            font-size: 0.9rem;
            opacity: 0.85;
        }

        .hero-image {
            flex: 1 1 320px;
            text-align: center;
        }

        .hero-image img {
            max-width: 420px;
            width: 100%;
            border-radius: 28px;
            box-shadow: 0 30px 60px rgba(0, 0, 0, 0.25);
        }

        .about-story {
            background: #fff7f2;
            padding: 90px 0;
        }

        .story-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
            gap: 40px;
            align-items: start;
        }

        .story-block h2 {
            font-size: 2.2rem;
            margin-bottom: 20px;
            color: #ff6b6b;
        }

        .story-block p {
            color: #514c48;
            line-height: 1.7;
            margin-bottom: 18px;
        }

        .story-highlights {
            display: grid;
            gap: 14px;
            margin-top: 14px;
        }

        .story-highlight {
            display: flex;
            gap: 12px;
            background: #ffffff;
            padding: 16px 18px;
            border-radius: 16px;
            box-shadow: 0 12px 30px rgba(255, 154, 158, 0.15);
        }

        .story-highlight i {
            color: #ff6b6b;
            font-size: 1.2rem;
            margin-top: 3px;
        }

        .story-highlight span {
            font-weight: 600;
            color: #2b2624;
        }

        .story-highlight p {
            margin: 6px 0 0;
            color: #514c48;
            line-height: 1.6;
        }

        .story-card {
            background: #ffffff;
            border-radius: 24px;
            padding: 30px;
            box-shadow: 0 25px 60px rgba(250, 128, 114, 0.15);
        }

        .story-card h3 {
            font-size: 1.5rem;
            margin-bottom: 20px;
            color: #2b2624;
        }

        .timeline {
            list-style: none;
            margin: 0;
            padding: 0;
            display: grid;
            gap: 18px;
        }

        .timeline li {
            position: relative;
            padding-left: 24px;
        }

        .timeline li::before {
            content: '';
            position: absolute;
            left: 0;
            top: 6px;
            width: 10px;
            height: 10px;
            border-radius: 50%;
            background: #ff6b6b;
            box-shadow: 0 0 0 6px rgba(255, 107, 107, 0.18);
        }

        .timeline strong {
            display: block;
            font-size: 1rem;
            color: #ff6b6b;
            margin-bottom: 4px;
        }

        .timeline p {
            margin: 0;
            color: #514c48;
            line-height: 1.6;
        }

        .about-quote {
            margin-top: 30px;
            background: linear-gradient(135deg, rgba(255, 207, 210, 0.35), rgba(255, 255, 255, 0.8));
            padding: 24px 28px;
            border-radius: 20px;
            display: flex;
            gap: 18px;
            align-items: flex-start;
        }

        .about-quote i {
            color: #ff6b6b;
            font-size: 1.6rem;
        }

        .about-quote blockquote {
            margin: 0;
            font-style: italic;
            color: #2b2624;
            line-height: 1.6;
        }

        .about-quote cite {
            display: block;
            margin-top: 10px;
            font-style: normal;
            font-weight: 600;
            color: #514c48;
        }

        .our-values {
            padding: 90px 0;
            background: #ffffff;
        }

        .values-header {
            text-align: center;
            max-width: 760px;
            margin: 0 auto 45px;
        }

        .values-header h2 {
            font-size: 2.3rem;
            margin-bottom: 14px;
            color: #2b2624;
        }

        .values-header p {
            color: #514c48;
            line-height: 1.7;
            margin: 0 auto 18px;
        }

        .values-badges {
            display: flex;
            justify-content: center;
            gap: 12px;
            flex-wrap: wrap;
        }

        .values-badge {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            background: #fdf3f2;
            border-radius: 999px;
            padding: 6px 16px;
            font-size: 0.85rem;
            font-weight: 600;
            color: #ff6b6b;
        }

        .values-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 26px;
        }

        .value-item {
            background: #fdf3f2;
            border-radius: 22px;
            padding: 28px;
            text-align: left;
            box-shadow: 0 14px 32px rgba(0, 0, 0, 0.08);
            transition: transform 0.3s ease, box-shadow 0.3s ease;
        }

        .value-item:hover {
            transform: translateY(-6px);
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.12);
        }

        .value-item i {
            font-size: 1.8rem;
            color: #ff6b6b;
            margin-bottom: 16px;
        }

        .value-item h3 {
            margin-bottom: 12px;
            color: #2b2624;
            font-size: 1.25rem;
        }

        .value-item p {
            margin: 0;
            color: #514c48;
            line-height: 1.6;
        }

        .commitment {
            padding: 90px 0;
            background: #f2f7ff;
        }

        .commitment-header {
            text-align: center;
            max-width: 720px;
            margin: 0 auto 48px;
        }

        .commitment-header h2 {
            font-size: 2.2rem;
            color: #2b2624;
            margin-bottom: 14px;
        }

        .commitment-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(260px, 1fr));
            gap: 24px;
        }

        .commitment-card {
            background: #ffffff;
            border-radius: 22px;
            padding: 26px;
            box-shadow: 0 14px 36px rgba(95, 142, 255, 0.12);
            border-top: 6px solid #6c8cff;
        }

        .commitment-card h3 {
            font-size: 1.25rem;
            color: #2b2624;
            margin-bottom: 12px;
        }

        .commitment-card p {
            color: #514c48;
            line-height: 1.6;
            margin: 0;
        }

        .about-cta {
            background: linear-gradient(135deg, #84fab0 0%, #8fd3f4 100%);
            color: #1f2d3d;
            padding: 80px 0;
        }

        .about-cta .cta-inner {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 28px;
        }

        .about-cta h2 {
            font-size: 2.2rem;
            margin-bottom: 12px;
        }

        .about-cta p {
            margin: 0;
            color: #1f2d3d;
            line-height: 1.6;
        }

        .about-cta .about-cta-button.primary {
            background: #1f2d3d;
            color: #ffffff;
        }

        .about-cta .about-cta-button.primary:hover {
            background: #162030;
        }

        @media (max-width: 960px) {
            .hero-copy h1 {
                font-size: 2.4rem;
            }

            .hero-image img {
                max-width: 100%;
            }

            .story-card {
                padding: 24px;
            }
        }

        @media (max-width: 640px) {
            .hero-actions {
                flex-direction: column;
                align-items: stretch;
            }

            .hero-stat {
                width: 100%;
            }

            .about-cta .cta-inner {
                flex-direction: column;
                text-align: center;
            }
        }
    </style>
</head>

<body>
    <?php include __DIR__ . '/../partials/header.php'; ?>

    <main>
        <section class="about-hero">
            <div class="container">
                <div class="hero-grid">
                    <div class="hero-copy">
                        <span class="hero-eyebrow"><i class="fas fa-star"></i> Since 2015</span>
                        <h1>We craft joyful wardrobes for growing imaginations</h1>
                        <p>Little Stars is a family-led studio creating play-ready looks that feel as good as they look. We blend thoughtful fabrics with whimsical details so every day feels like a celebration.</p>
                        <div class="hero-actions">
                            <a href="<?php echo $prefix; ?>pages/shop.php" class="about-cta-button primary">Shop kidswear</a>
                            <a href="<?php echo $prefix; ?>pages/contact.php" class="about-cta-button secondary">Talk with our team</a>
                        </div>
                        <div class="hero-stats">
                            <div class="hero-stat">
                                <strong>50k+</strong>
                                <span>Happy families dressed</span>
                            </div>
                            <div class="hero-stat">
                                <strong>1,200+</strong>
                                <span>Play-tested styles</span>
                            </div>
                            <div class="hero-stat">
                                <strong>98%</strong>
                                <span>Repeat customers</span>
                            </div>
                        </div>
                    </div>
                    <div class="hero-image">
                        <img src="https://images.pexels.com/photos/3661264/pexels-photo-3661264.jpeg?auto=compress&cs=tinysrgb&w=900" alt="Parents and children enjoying Little Stars outfits">
                    </div>
                </div>
            </div>
        </section>

        <section class="about-story">
            <div class="container">
                <div class="story-grid">
                    <div class="story-block">
                        <h2>Our story</h2>
                        <p>We started Little Stars in a sunny studio with one dream: to make clothes that keep up with the endless energy of childhood while nurturing the planet they will inherit. Every collection begins with listening to families, sketching together, and sourcing mindful materials.</p>
                        <p>Today, our team of designers, parents, and kid testers co-create pieces that mix durability with delight. From first steps to first recitals, we're here cheering on every milestone.</p>
                        <div class="story-highlights">
                            <div class="story-highlight">
                                <i class="fas fa-seedling"></i>
                                <div>
                                    <span>Thoughtful materials</span>
                                    <p>Organic cottons, recycled blends, and dyes that keep delicate skin happy.</p>
                                </div>
                            </div>
                            <div class="story-highlight">
                                <i class="fas fa-hands-helping"></i>
                                <div>
                                    <span>People-first production</span>
                                    <p>Partner workshops with fair wages, safe spaces, and transparent sourcing.</p>
                                </div>
                            </div>
                            <div class="story-highlight">
                                <i class="fas fa-star"></i>
                                <div>
                                    <span>Designed with kids</span>
                                    <p>Every item is play-tested by real Little Stars before it reaches our shelves.</p>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="story-card">
                        <h3>Moments that shaped us</h3>
                        <ul class="timeline">
                            <li>
                                <strong>2015 - The beginning</strong>
                                <p>Our founders launch Little Stars with a handful of handmade dresses and tees.</p>
                            </li>
                            <li>
                                <strong>2017 - Community pop-ups</strong>
                                <p>We host family workshops, letting kids help pick prints and features.</p>
                            </li>
                            <li>
                                <strong>2020 - Earth kinder fabrics</strong>
                                <p>Introduced our signature EcoPlay line with recycled fibers and planet-friendly trims.</p>
                            </li>
                            <li>
                                <strong>2023 - Giving back</strong>
                                <p>For every outfit sold, we donate school essentials to children in need.</p>
                            </li>
                        </ul>
                        <div class="about-quote">
                            <i class="fas fa-quote-left"></i>
                            <div>
                                <blockquote>"Little Stars has become part of our family memories. The clothes last through every adventure - and the team listens like old friends."</blockquote>
                                <cite>Alicia, mom of two explorers</cite>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <!-- <section class="our-values">
            <div class="container">
                <div class="values-header">
                    <h2>What families love about us</h2>
                    <p>Every collection is built around comfort, creativity, and care. Here is how we make growing up feel a little more magical for parents and kids alike.</p>
                    <div class="values-badges">
                        <span class="values-badge"><i class="fas fa-leaf"></i> Conscious crafting</span>
                        <span class="values-badge"><i class="fas fa-hands"></i> Family owned</span>
                        <span class="values-badge"><i class="fas fa-shipping-fast"></i> Free exchanges</span>
                    </div>
                </div>
                <div class="values-grid">
                    <div class="value-item">
                        <i class="fas fa-feather"></i>
                        <h3>Gentle comfort</h3>
                        <p>Soft seams, flexible waistbands, and breathable fabrics make outfit changes easy.</p>
                    </div>
                    <div class="value-item">
                        <i class="fas fa-recycle"></i>
                        <h3>Sustainable choices</h3>
                        <p>We offset production, reduce waste, and reuse packaging wherever possible.</p>
                    </div>
                    <div class="value-item">
                        <i class="fas fa-puzzle-piece"></i>
                        <h3>Mix & match magic</h3>
                        <p>Color stories and prints that effortlessly mix for morning routines without fuss.</p>
                    </div>
                    <div class="value-item">
                        <i class="fas fa-headset"></i>
                        <h3>Care team on call</h3>
                        <p>Real humans ready to help with sizing, gifting, and every 'uh-oh' moment.</p>
                    </div>
                </div>
            </div>
        </section> -->

        <section class="commitment">
            <div class="container">
                <div class="commitment-header">
                    <h2>Our promise to every Little Star</h2>
                    <p>From concept to delivery, we obsess over the details so parents can relax and kids can shine.</p>
                </div>
                <div class="commitment-grid">
                    <div class="commitment-card">
                        <h3>Planet-friendly packaging</h3>
                        <p>Orders arrive in recyclable mailers and reusable garment bags designed for playroom storage.</p>
                    </div>
                    <div class="commitment-card">
                        <h3>Fit guarantee</h3>
                        <p>Free exchanges within 30 days - no hassle, no fine print - until the fit is just right.</p>
                    </div>
                    <div class="commitment-card">
                        <h3>Family giveback</h3>
                        <p>We fund weekend meal kits with every purchase and volunteer monthly with local charities.</p>
                    </div>
                </div>
            </div>
        </section>

        <section class="about-cta">
            <div class="container">
                <div class="cta-inner">
                    <div>
                        <h2>Ready to outfit their next adventure?</h2>
                        <p>Explore our latest drops, build wish lists, and join the Little Stars family for early access and surprises.</p>
                    </div>
                    <div class="hero-actions">
                        <a href="<?php echo $prefix; ?>pages/shop.php" class="about-cta-button primary">Start shopping</a>
                        <a href="<?php echo $prefix; ?>pages/auth/register.php" class="about-cta-button secondary">Join our newsletter</a>
                    </div>
                </div>
            </div>
        </section>
    </main>

    <?php include __DIR__ . '/../partials/footer.php'; ?>
    <button class="scroll-to-top" style="display: none;"><i class="fas fa-chevron-up"></i></button>

    <script src="<?php echo $prefix; ?>assets/script.js"></script>
</body>

</html>