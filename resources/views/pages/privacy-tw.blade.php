@extends('layouts.app-tw')

@section('title', 'Privacy Policy')

@section('content')
<div class="max-w-4xl mx-auto">
    <x-page-header title="Privacy Policy" />

    <div class="card-tw p-6 space-y-8">
        <section>
            <h2 class="text-xl font-semibold text-foreground mb-4 flex items-center gap-2">
                <span class="bg-primary text-primary-foreground w-8 h-8 rounded-full flex items-center justify-center text-sm">1</span>
                General Policy
            </h2>
            <ul class="space-y-2 text-muted-foreground ml-10">
                <li class="flex items-start gap-2">
                    <i class="bi bi-check-circle text-success mt-1"></i>
                    <span>We respect your privacy and strive to keep your data safe and secure.</span>
                </li>
                <li class="flex items-start gap-2">
                    <i class="bi bi-check-circle text-success mt-1"></i>
                    <span>We don't use your data for any purpose other than your use and interaction with this site.</span>
                </li>
                <li class="flex items-start gap-2">
                    <i class="bi bi-check-circle text-success mt-1"></i>
                    <span>We don't sell your data. We share it only with the services that help us run the site, which are listed in section 3. Sensitive data such as passwords are encrypted and not available to users or administrators.</span>
                </li>
                <li class="flex items-start gap-2">
                    <i class="bi bi-check-circle text-success mt-1"></i>
                    <span>We display no advertisements and share no data with advertisers.</span>
                </li>
            </ul>
        </section>

        <section>
            <h2 class="text-xl font-semibold text-foreground mb-4 flex items-center gap-2">
                <span class="bg-primary text-primary-foreground w-8 h-8 rounded-full flex items-center justify-center text-sm">2</span>
                Types and Purpose of Collected Information
            </h2>
            <ul class="space-y-4 text-muted-foreground ml-10">
                <li>
                    <strong class="text-foreground">Personal information.</strong>
                    Your name, email address, bio, event data and other information you provide when signing up or sharing event data via a form. This data is collected to identify you as a user of the app to administrators as well as other site users.
                </li>
                <li>
                    <strong class="text-foreground">Facebook Data.</strong>
                    We no longer offer any Facebook integration. The app does not collect, use, or store any private Facebook data, and no previously imported private Facebook data is retained.
                </li>
                <li>
                    <strong class="text-foreground">Settings and Account information.</strong>
                    We store data such as your notification preferences, time zone, theme choice and other settings data you submit while using the site. This data is collected to improve the overall user experience and retain your preferences.
                </li>
                <li>
                    <strong class="text-foreground">Activity records.</strong>
                    We record sign-ins, changes to listings, searches and clicks on ticket links, along with your IP address. For searches and ticket clicks we also record your browser type. Search and ticket click records are deleted after a year. This data is used to keep the site secure and to understand which events people are interested in.
                </li>
            </ul>
        </section>

        <section>
            <h2 class="text-xl font-semibold text-foreground mb-4 flex items-center gap-2">
                <span class="bg-primary text-primary-foreground w-8 h-8 rounded-full flex items-center justify-center text-sm">3</span>
                Third-Party Services
            </h2>
            <p class="text-muted-foreground ml-10 mb-4">
                We use the services below to run the site. When a page loads something from one of them, that service receives your IP address and basic details about your browser. Some of them may also set cookies.
            </p>
            <ul class="space-y-4 text-muted-foreground ml-10">
                <li>
                    <strong class="text-foreground">Google Analytics and Google Tag Manager.</strong>
                    We use Google Analytics to see how many people visit and which pages they use. It sets cookies and sends Google details of the pages you view. It also tells Google when someone signs up, verifies their email, signs in, follows something, says they're going to an event or adds an event, without saying who. Google Tag Manager loads instead if your browser has JavaScript turned off. This data is collected to help us improve the site.
                </li>
                <li>
                    <strong class="text-foreground">Google reCAPTCHA.</strong>
                    The sign-up page and the page that emails you a sign-in code use reCAPTCHA to check that they are used by people. Google receives information about your browser and how you use that page. This data is used to prevent spam accounts.
                </li>
                <li>
                    <strong class="text-foreground">Google Fonts.</strong>
                    Our Wrapped pages load their lettering from Google.
                </li>
                <li>
                    <strong class="text-foreground">YouTube.</strong>
                    Our Help page shows videos hosted by YouTube, which is owned by Google. YouTube may set cookies when that page loads, even if you don't play a video.
                </li>
                <li>
                    <strong class="text-foreground">SoundCloud and Bandcamp.</strong>
                    Event, artist and other pages can show music players from SoundCloud and Bandcamp. A player loads when it comes into view, before you press play, and the service may set its own cookies.
                </li>
                <li>
                    <strong class="text-foreground">jsDelivr and Cloudflare.</strong>
                    Most pages load icons and code from the jsDelivr and Cloudflare (cdnjs) networks. These files make the menus, calendar and photo viewer work.
                </li>
                <li>
                    <strong class="text-foreground">DigitalOcean.</strong>
                    The site, its database and the photos you upload are hosted by DigitalOcean. Your account data and anything you post are stored there.
                </li>
                <li>
                    <strong class="text-foreground">Mailgun.</strong>
                    We send our email through Mailgun, including account messages, reminders and event updates. Mailgun receives your email address and the content of each message.
                </li>
                <li>
                    <strong class="text-foreground">Sentry.</strong>
                    When something on the site breaks, an error report goes to Sentry so that we can fix it. A report can include the page address, details about your browser and the information being submitted at the time.
                </li>
                <li>
                    <strong class="text-foreground">Anthropic.</strong>
                    When you add an event, artist, venue or series, you can press Analyze Image to fill in the form from a flyer. The image is then sent to Anthropic's Claude AI, which reads the details from it. Nothing is sent if you don't press the button.
                </li>
            </ul>
        </section>

        <section>
            <h2 class="text-xl font-semibold text-foreground mb-4 flex items-center gap-2">
                <span class="bg-primary text-primary-foreground w-8 h-8 rounded-full flex items-center justify-center text-sm">4</span>
                How You Can Request Deletion of Data
            </h2>
            <p class="text-muted-foreground ml-10">
                You can request the deletion of any or all of your data by emailing the administrator at
                <a href="mailto:{{ Config::get('app.admin') }}" class="text-primary hover:underline">{{ Config::get('app.admin') }}</a>
                and they will follow up within two business days.
            </p>
        </section>

        <div class="border-t border-border pt-6 mt-8">
            <p class="text-muted-foreground">
                Direct any other questions to <strong class="text-foreground">{{ Config::get('app.admin') }}</strong>
            </p>
        </div>
    </div>
</div>
@stop
