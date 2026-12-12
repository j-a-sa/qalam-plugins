<?php

return [
    'title' => 'Page templates',
    'intro' => 'Ready-made pages built from sections. Create a draft from one, then change the text and colours to suit your site.',
    'own' => 'Your templates',
    'all' => 'All',
    'filter' => 'Template category',
    'language' => 'Page language',
    'preview' => 'Open preview',
    'preview_of' => 'Preview: :name',
    'create' => 'Create page',
    'created' => 'Draft page created from the template',
    'insert' => 'Insert a template',
    'insert_help' => 'Adds every section of the template at the end of this page. You can undo it.',
    'insert_button' => 'Insert',
    'choose' => 'Choose a template…',
    'gallery_link' => 'Browse templates with previews',
    'insert_failed' => 'The template could not be inserted',
    'insert_failed_help' => 'Nothing on the page was changed. Choose a template from the list and try again.',
    'fallback' => 'Template text is not available in this language, so it will be in :language.',
    'categories' => [
        'marketing' => 'Marketing',
        'business' => 'Business',
        'events' => 'Events and launches',
        'support' => 'Support',
    ],
    'items' => [
        'landing' => [
            'name' => 'Landing page',
            'description' => 'A focused page for one offer: headline, proof, benefits, how it works and a clear call to action.',
            'hero' => [
                'eyebrow' => 'Trusted by growing teams',
                'heading' => 'Everything your business needs to grow online',
                'text' => 'Launch faster, reach more customers and manage your work from one place, without technical headaches.',
                'primary' => 'Get started',
                'secondary' => 'See the benefits',
            ],
            'stats' => [
                'items' => [
                    ['value' => '+1,200', 'label' => 'Happy customers'],
                    ['value' => '98%', 'label' => 'Satisfaction rate'],
                    ['value' => '24/7', 'label' => 'Support'],
                    ['value' => '10', 'label' => 'Years of experience'],
                ],
            ],
            'features' => [
                'heading' => 'Why customers choose us',
                'intro' => 'Practical benefits you notice from the first day.',
                'items' => [
                    ['title' => 'Quick to set up', 'text' => 'Be up and running in minutes, with no complicated steps.'],
                    ['title' => 'Built around your goals', 'text' => 'Every feature is there to help you reach a clear result.'],
                    ['title' => 'Safe and reliable', 'text' => 'Your data is protected and backed up around the clock.'],
                    ['title' => 'Results you can measure', 'text' => 'Clear reports show what works and what needs attention.'],
                    ['title' => 'A team by your side', 'text' => 'Specialists who answer quickly and follow up until it is solved.'],
                    ['title' => 'Clear pricing', 'text' => 'One simple price with no hidden fees or surprises.'],
                ],
            ],
            'steps' => [
                'heading' => 'How it works',
                'intro' => 'Three simple steps between you and the result.',
                'items' => [
                    ['title' => 'Tell us what you need', 'text' => 'Send a short request describing your goal.'],
                    ['title' => 'We prepare your plan', 'text' => 'You receive a clear proposal with timing and cost.'],
                    ['title' => 'You see the results', 'text' => 'We deliver, then stay with you after launch.'],
                ],
            ],
            'reasons' => [
                'heading' => 'What you get',
                'items' => [
                    ['title' => 'Guaranteed quality', 'text' => 'We review every detail before it reaches you.'],
                    ['title' => 'On-time delivery', 'text' => 'Agreed dates are commitments, not estimates.'],
                    ['title' => 'Full confidentiality', 'text' => 'Your information stays private at every stage.'],
                    ['title' => 'Satisfaction first', 'text' => 'We keep refining until you are happy with the result.'],
                ],
            ],
            'cta' => [
                'heading' => 'Ready to begin?',
                'text' => 'Join hundreds of customers who started with one small step.',
                'primary' => 'Start now',
                'secondary' => 'Talk to us',
            ],
        ],
        'product-launch' => [
            'name' => 'Product launch',
            'description' => 'Announce a new product with its highlights, use cases, a limited launch offer and prices.',
            'hero' => [
                'eyebrow' => 'New release',
                'heading' => 'Meet the product that changes how you work',
                'text' => 'Smarter, lighter and faster. Designed around what you asked for, and ready today.',
                'primary' => 'Order now',
                'secondary' => 'Discover more',
            ],
            'features' => [
                'heading' => 'What is new',
                'intro' => 'Four improvements you will feel straight away.',
                'items' => [
                    ['title' => 'Twice as fast', 'text' => 'Do in seconds what used to take minutes.'],
                    ['title' => 'A refined design', 'text' => 'Clean lines and details made with care.'],
                    ['title' => 'Lasts all day', 'text' => 'Dependable performance from morning to night.'],
                    ['title' => 'Two-year warranty', 'text' => 'Full cover and free maintenance.'],
                ],
            ],
            'tabs' => [
                'heading' => 'Made for every use',
                'items' => [
                    ['title' => 'At home', 'body' => "Simple enough for the whole family, with settings that suit everyone.\n\nSet it up once and it takes care of the rest."],
                    ['title' => 'At work', 'body' => "Helps your team finish daily tasks in less time.\n\nWorks with the tools you already use."],
                    ['title' => 'On the move', 'body' => "Light, easy to carry and ready wherever you are.\n\nKeeps working even without an internet connection."],
                ],
            ],
            'stats' => [
                'heading' => 'In numbers',
                'items' => [
                    ['value' => '2x', 'label' => 'Faster performance'],
                    ['value' => '40%', 'label' => 'Less energy'],
                    ['value' => '5,000+', 'label' => 'Early orders'],
                ],
            ],
            'offer' => [
                'heading' => 'Launch offer ends in',
                'text' => 'Order before the timer runs out and save 20%.',
                'expired' => 'The launch offer has ended. The product is still available at its regular price.',
            ],
            'pricing' => [
                'heading' => 'Choose your edition',
                'intro' => 'Both editions include free delivery.',
                'plans' => [
                    ['name' => 'Standard', 'price' => '$199', 'period' => 'one payment', 'features' => "All core features\nOne-year warranty\nEmail support", 'button_label' => 'Order Standard'],
                    ['name' => 'Pro', 'price' => '$299', 'period' => 'one payment', 'features' => "Everything in Standard\nTwo-year warranty\nPriority support\nFree accessories", 'button_label' => 'Order Pro'],
                ],
            ],
            'cta' => [
                'heading' => 'Be among the first',
                'text' => 'Launch stock is limited. Reserve yours today.',
                'primary' => 'Reserve now',
            ],
        ],
        'pricing' => [
            'name' => 'Pricing',
            'description' => 'Three plans side by side, a comparison table, what every plan includes, and answers to billing questions.',
            'hero' => [
                'eyebrow' => 'Plans and pricing',
                'heading' => 'A simple plan for every stage',
                'text' => 'Start small and upgrade when you need to. No contracts and no hidden fees.',
            ],
            'plans' => [
                'items' => [
                    ['name' => 'Starter', 'price' => '$9', 'period' => 'month', 'features' => "One user\nCore features\nEmail support\nMonthly updates", 'button_label' => 'Choose Starter'],
                    ['name' => 'Professional', 'price' => '$29', 'period' => 'month', 'features' => "Up to 10 users\nAll features\nPriority support\nAdvanced reports\nWeekly backups", 'button_label' => 'Choose Professional'],
                    ['name' => 'Business', 'price' => '$79', 'period' => 'month', 'features' => "Unlimited users\nDedicated account manager\nPhone support\nCustom reports\nDaily backups", 'button_label' => 'Choose Business'],
                ],
            ],
            'included' => [
                'heading' => 'Included in every plan',
                'intro' => 'Whichever plan you pick, you get the essentials.',
                'items' => [
                    ['title' => 'Data protection', 'text' => 'Encryption and continuous monitoring.'],
                    ['title' => 'Helpful support', 'text' => 'Real people who answer your questions.'],
                    ['title' => 'Fast performance', 'text' => 'A reliable service that stays quick.'],
                    ['title' => 'Secure payment', 'text' => 'Trusted payment methods only.'],
                    ['title' => 'Free updates', 'text' => 'New features at no extra cost.'],
                    ['title' => 'Arabic and English', 'text' => 'A full interface in both languages.'],
                ],
            ],
            'compare' => [
                'heading' => 'Compare the plans',
                'feature' => 'Feature',
                'columns' => [
                    ['title' => 'Starter'],
                    ['title' => 'Professional'],
                    ['title' => 'Business'],
                ],
                'rows' => [
                    ['label' => 'Users', 'c1_type' => 'text', 'c1' => '1', 'c2_type' => 'text', 'c2' => 'Up to 10', 'c3_type' => 'text', 'c3' => 'Unlimited'],
                    ['label' => 'Core features', 'c1_type' => 'yes', 'c2_type' => 'yes', 'c3_type' => 'yes'],
                    ['label' => 'Advanced reports', 'c1_type' => 'no', 'c2_type' => 'yes', 'c3_type' => 'yes'],
                    ['label' => 'Priority support', 'c1_type' => 'no', 'c2_type' => 'yes', 'c3_type' => 'yes'],
                    ['label' => 'Backups', 'c1_type' => 'no', 'c2_type' => 'text', 'c2' => 'Weekly', 'c3_type' => 'text', 'c3' => 'Daily'],
                    ['label' => 'Phone support', 'c1_type' => 'no', 'c2_type' => 'no', 'c3_type' => 'yes'],
                    ['label' => 'Dedicated account manager', 'c1_type' => 'no', 'c2_type' => 'no', 'c3_type' => 'yes'],
                ],
            ],
            'questions' => [
                'heading' => 'Billing questions',
                'items' => [
                    ['title' => 'Can I change my plan later?', 'body' => 'Yes. Upgrade or downgrade at any time and the difference is calculated automatically.'],
                    ['title' => 'What happens to my data when I downgrade?', 'body' => 'Your data stays safe. Only the features of the higher plan are paused.'],
                    ['title' => 'Which payment methods do you accept?', 'body' => 'Bank cards and bank transfer. An invoice is sent to your email after every payment.'],
                    ['title' => 'Can I cancel at any time?', 'body' => 'Yes, with no cancellation fees. Your plan stays active until the end of the paid period.'],
                    ['title' => 'Is there a refund?', 'body' => 'You can ask for a full refund within 14 days of your first payment.'],
                ],
            ],
            'cta' => [
                'heading' => 'Not sure which plan suits you?',
                'text' => 'Tell us about your needs and we will recommend the right one.',
                'primary' => 'Compare plans',
                'secondary' => 'Contact sales',
            ],
        ],
        'app-download' => [
            'name' => 'App download',
            'description' => 'Introduce a mobile app: what it does, how to start, why to trust it and where to download it.',
            'hero' => [
                'eyebrow' => 'Now on your phone',
                'heading' => 'Everything you need, in one app',
                'text' => 'Follow your orders, manage your account and get alerts the moment something changes.',
                'primary' => 'Download for iPhone',
                'secondary' => 'Download for Android',
            ],
            'features' => [
                'heading' => 'Designed to make your day easier',
                'items' => [
                    ['title' => 'A simple interface', 'text' => 'Reach what you want in two taps.'],
                    ['title' => 'Instant alerts', 'text' => 'Know about every update as it happens.'],
                    ['title' => 'Synced everywhere', 'text' => 'Your data stays up to date on all your devices.'],
                ],
            ],
            'steps' => [
                'heading' => 'Start in a minute',
                'items' => [
                    ['title' => 'Download the app', 'text' => 'Free from the App Store and Google Play.'],
                    ['title' => 'Create your account', 'text' => 'Only your phone number is needed.'],
                    ['title' => 'Start using it', 'text' => 'All features are ready from the first moment.'],
                ],
            ],
            'trust' => [
                'heading' => 'An app you can rely on',
                'items' => [
                    ['title' => 'Your privacy comes first', 'text' => 'We never share your data with anyone.'],
                    ['title' => 'Works offline', 'text' => 'Browse your content without a connection.'],
                    ['title' => 'Light and fast', 'text' => 'Takes little space and is gentle on the battery.'],
                    ['title' => 'Loved by its users', 'text' => 'Rated 4.8 out of 5 in the app stores.'],
                ],
            ],
            'stats' => [
                'items' => [
                    ['value' => '250K+', 'label' => 'Downloads'],
                    ['value' => '4.8', 'label' => 'Average rating'],
                    ['value' => '99.9%', 'label' => 'Uptime'],
                ],
            ],
            'cta' => [
                'heading' => 'Download the app today',
                'text' => 'Free, with no adverts.',
                'primary' => 'App Store',
                'secondary' => 'Google Play',
            ],
        ],
        'about' => [
            'name' => 'About us',
            'description' => 'Tell your story: mission and vision, key numbers, a timeline of milestones, your team and the values you work by.',
            'hero' => [
                'eyebrow' => 'About us',
                'heading' => 'We build lasting relationships, not just projects',
                'text' => 'A team that believes good work starts with listening. For more than ten years we have helped our clients turn ideas into results.',
            ],
            'pillars' => [
                'items' => [
                    ['title' => 'Our mission', 'text' => 'To offer dependable, honest solutions that make our clients’ work easier.'],
                    ['title' => 'Our vision', 'text' => 'To be the first choice for anyone looking for quality in our field.'],
                    ['title' => 'Our promise', 'text' => 'We do what we say, and we say what we can do.'],
                ],
            ],
            'stats' => [
                'heading' => 'Our journey in numbers',
                'items' => [
                    ['value' => '10+', 'label' => 'Years of experience'],
                    ['value' => '350', 'label' => 'Completed projects'],
                    ['value' => '45', 'label' => 'Team members'],
                    ['value' => '12', 'label' => 'Cities we serve'],
                ],
            ],
            'story' => [
                'heading' => 'Our story',
                'intro' => 'From a small office to a team serving clients across the region.',
                'items' => [
                    ['date' => '2014', 'title' => 'The beginning', 'text' => 'Three founders, one idea and a small office.'],
                    ['date' => '2017', 'title' => 'First growth', 'text' => 'Our first major clients, and a team that doubled.'],
                    ['date' => '2020', 'title' => 'Expansion', 'text' => 'New branches and services in several cities.'],
                    ['date' => 'Today', 'title' => 'Still growing', 'text' => 'We keep learning and improving with every project.'],
                ],
            ],
            'team' => [
                'heading' => 'The people behind the work',
                'intro' => 'A small team that knows every client by name.',
                'members' => [
                    ['name' => 'Sarah Al-Otaibi', 'role' => 'Chief executive', 'bio' => 'Leads the team and keeps us close to our clients.'],
                    ['name' => 'Khalid Al-Mansour', 'role' => 'Head of operations', 'bio' => 'Makes sure every project is delivered on time.'],
                    ['name' => 'Noura Al-Harbi', 'role' => 'Design lead', 'bio' => 'Turns ideas into clear, simple experiences.'],
                    ['name' => 'Omar Al-Zahrani', 'role' => 'Client success', 'bio' => 'Your first contact, from the first call onwards.'],
                ],
            ],
            'values' => [
                'heading' => 'What we believe in',
                'items' => [
                    ['title' => 'Care for the client', 'text' => 'Your success is the measure of ours.'],
                    ['title' => 'Excellence', 'text' => 'We do not hand over work we are not proud of.'],
                    ['title' => 'Team spirit', 'text' => 'Great results come from working together.'],
                    ['title' => 'Honesty', 'text' => 'Clear in our promises, prices and deadlines.'],
                ],
            ],
            'cta' => [
                'heading' => 'We would love to meet you',
                'text' => 'Tell us about your project and let us see how we can help.',
                'primary' => 'Get in touch',
            ],
        ],
        'services' => [
            'name' => 'Services',
            'description' => 'List what you offer, explain how you work and why clients choose you, then invite a request.',
            'hero' => [
                'eyebrow' => 'Our services',
                'heading' => 'Complete solutions, tailored to you',
                'text' => 'From the first idea to launch and beyond, one team looks after everything.',
                'primary' => 'Request a service',
            ],
            'services' => [
                'heading' => 'What we offer',
                'intro' => 'Choose a single service or let us handle the whole project.',
                'items' => [
                    ['title' => 'Consulting', 'text' => 'We study your needs and draw a clear plan.'],
                    ['title' => 'Design', 'text' => 'A visual identity and interfaces that reflect who you are.'],
                    ['title' => 'Development', 'text' => 'Fast, secure websites and applications.'],
                    ['title' => 'Marketing', 'text' => 'Campaigns that reach the right audience.'],
                    ['title' => 'Maintenance', 'text' => 'Continuous follow-up, updates and fixes.'],
                    ['title' => 'Training', 'text' => 'We prepare your team to run things with confidence.'],
                ],
            ],
            'process' => [
                'heading' => 'How we work',
                'intro' => 'A clear path so you always know where your project stands.',
                'items' => [
                    ['title' => 'Listen', 'text' => 'A session to understand your goals and audience.'],
                    ['title' => 'Plan', 'text' => 'A written proposal with scope, time and cost.'],
                    ['title' => 'Build', 'text' => 'Regular updates and reviews at every stage.'],
                    ['title' => 'Deliver', 'text' => 'Handover, training and support after launch.'],
                ],
            ],
            'why' => [
                'heading' => 'Why work with us',
                'items' => [
                    ['title' => 'Proven experience', 'text' => 'Hundreds of projects in different fields.'],
                    ['title' => 'Respect for time', 'text' => 'We deliver on the date we agreed.'],
                    ['title' => 'Fair prices', 'text' => 'Clear quotes that match the value you receive.'],
                    ['title' => 'Easy communication', 'text' => 'One contact person who knows your project.'],
                ],
            ],
            'cta' => [
                'heading' => 'Tell us about your project',
                'text' => 'We reply within one working day with a free consultation.',
                'primary' => 'Request a quote',
                'secondary' => 'Call us',
            ],
        ],
        'portfolio' => [
            'name' => 'Portfolio',
            'description' => 'Show selected work with short summaries, results in numbers and what clients say.',
            'hero' => [
                'eyebrow' => 'Our work',
                'heading' => 'Work we are proud of',
                'text' => 'A selection of projects we delivered for clients in different sectors.',
                'primary' => 'Browse the projects',
            ],
            'work' => [
                'heading' => 'Selected projects',
                'intro' => 'Each project began with a challenge and ended with a measurable result.',
                'items' => [
                    ['title' => 'Government services portal', 'text' => 'A redesign that cut the time to complete a request by half.'],
                    ['title' => 'Online store', 'text' => 'A new shopping experience that raised sales by 60%.'],
                    ['title' => 'News platform', 'text' => 'A fast site that serves a million visits a month.'],
                    ['title' => 'Restaurant chain', 'text' => 'Online ordering and table booking across 20 branches.'],
                    ['title' => 'Medical centre', 'text' => 'Appointment booking that reduced waiting at reception.'],
                    ['title' => 'Travel agency', 'text' => 'A booking site with offers updated every day.'],
                ],
            ],
            'stats' => [
                'items' => [
                    ['value' => '120+', 'label' => 'Projects delivered'],
                    ['value' => '80', 'label' => 'Clients'],
                    ['value' => '15', 'label' => 'Awards'],
                    ['value' => '9', 'label' => 'Sectors'],
                ],
            ],
            'voices' => [
                'heading' => 'What our clients say',
                'items' => [
                    ['title' => '“They understood what we wanted from the first meeting.”', 'text' => 'Marketing manager, retail company'],
                    ['title' => '“Delivered on time, and better than we expected.”', 'text' => 'Founder, online store'],
                    ['title' => '“A professional team that is easy to work with.”', 'text' => 'Operations manager, medical centre'],
                    ['title' => '“The results showed in the first month.”', 'text' => 'Director, travel agency'],
                ],
            ],
            'process' => [
                'heading' => 'How a project comes to life',
                'items' => [
                    ['title' => 'Discovery', 'text' => 'We learn about your audience and your goals.'],
                    ['title' => 'Design and build', 'text' => 'We work in short stages and share progress with you.'],
                    ['title' => 'Launch and follow-up', 'text' => 'We measure the results and keep improving.'],
                ],
            ],
            'cta' => [
                'heading' => 'Your project could be next',
                'text' => 'Let us talk about your idea.',
                'primary' => 'Start your project',
            ],
        ],
        'contact' => [
            'name' => 'Contact us',
            'description' => 'Phone, email, address and working hours, with a map of your location.',
            'hero' => [
                'eyebrow' => 'Contact us',
                'heading' => 'We are happy to hear from you',
                'text' => 'Have a question or a request? Choose the way that suits you and we will reply as soon as we can.',
            ],
            'ways' => [
                'items' => [
                    ['title' => 'Phone', 'text' => '+966 50 000 0000'],
                    ['title' => 'Email', 'text' => 'info@example.com'],
                    ['title' => 'Address', 'text' => 'King Fahd Road, Riyadh, Saudi Arabia'],
                    ['title' => 'Working hours', 'text' => 'Sunday to Thursday, 9 am to 5 pm'],
                ],
            ],
            'map' => [
                'heading' => 'Find us',
                'address' => 'King Fahd Road, Riyadh',
            ],
            'cta' => [
                'heading' => 'Prefer to talk now?',
                'text' => 'Our team is available during working hours.',
                'primary' => 'Call us',
                'secondary' => 'Send an email',
            ],
        ],
        'event' => [
            'name' => 'Event',
            'description' => 'A conference or workshop page: countdown, date and place, schedule, speakers, tickets and a venue map.',
            'hero' => [
                'eyebrow' => 'Annual conference',
                'heading' => 'The Future of Digital Business Forum',
                'text' => 'Two days of talks, workshops and meetings with leading specialists.',
                'primary' => 'Book your seat',
                'secondary' => 'View the schedule',
            ],
            'countdown' => [
                'heading' => 'The forum starts in',
                'expired' => 'The forum has started. Welcome!',
            ],
            'details' => [
                'items' => [
                    ['title' => 'Date', 'text' => 'Two days, from 9 am to 6 pm'],
                    ['title' => 'Venue', 'text' => 'Conference centre, Riyadh'],
                    ['title' => 'Attendance', 'text' => 'More than 500 participants'],
                ],
            ],
            'schedule' => [
                'heading' => 'Schedule',
                'items' => [
                    ['title' => 'Day one', 'body' => "9:00 Registration and welcome\n10:00 Opening talk\n11:30 Panel: where the market is heading\n2:00 Practical workshops\n5:00 Networking"],
                    ['title' => 'Day two', 'body' => "9:30 Success stories\n11:00 Workshop: from idea to product\n1:30 Open discussions\n3:30 Closing talk\n4:30 Awards ceremony"],
                    ['title' => 'Workshops', 'body' => "Planning a digital product\nMeasuring marketing results\nBuilding a team that works remotely\n\nSeats are limited. Choose your workshop when you register."],
                ],
            ],
            'speakers' => [
                'heading' => 'Speakers',
                'intro' => 'Specialists sharing practical experience.',
                'items' => [
                    ['title' => 'Speaker name', 'text' => 'Chief executive, technology company'],
                    ['title' => 'Speaker name', 'text' => 'Digital marketing consultant'],
                    ['title' => 'Speaker name', 'text' => 'Product manager'],
                    ['title' => 'Speaker name', 'text' => 'Entrepreneur and investor'],
                ],
            ],
            'tickets' => [
                'heading' => 'Tickets',
                'intro' => 'Seats are limited. Early booking is recommended.',
                'plans' => [
                    ['name' => 'One day', 'price' => '$50', 'period' => 'person', 'features' => "Entry for one day\nAll talks\nCoffee breaks", 'button_label' => 'Book one day'],
                    ['name' => 'Full pass', 'price' => '$90', 'period' => 'person', 'features' => "Entry for both days\nAll talks\nOne workshop\nLunch\nCertificate of attendance", 'button_label' => 'Book the full pass'],
                    ['name' => 'Group', 'price' => '$350', 'period' => '5 people', 'features' => "Five full passes\nReserved seating\nGroup workshop", 'button_label' => 'Book for a group'],
                ],
            ],
            'venue' => [
                'heading' => 'Venue',
                'address' => 'Conference centre, Riyadh',
            ],
        ],
        'coming-soon' => [
            'name' => 'Coming soon',
            'description' => 'A short page with a countdown for a site or product that is not open yet.',
            'countdown' => [
                'heading' => 'Something new is on its way',
                'text' => 'We are putting the final touches in place. Come back soon.',
                'expired' => 'We are open. Thank you for waiting!',
                'button' => 'Ask to be notified',
            ],
            'features' => [
                'heading' => 'What to expect',
                'items' => [
                    ['title' => 'A fresh experience', 'text' => 'A new design that is easier to use.'],
                    ['title' => 'Better performance', 'text' => 'Faster pages on every device.'],
                    ['title' => 'Opening offers', 'text' => 'Special gifts for our first visitors.'],
                ],
            ],
            'cta' => [
                'heading' => 'Stay in touch',
                'text' => 'Write to us and we will tell you the moment we open.',
                'primary' => 'Email us',
            ],
        ],
        'faq' => [
            'name' => 'Questions and answers',
            'description' => 'Common questions that open one at a time, with ways to get more help.',
            'hero' => [
                'eyebrow' => 'Help centre',
                'heading' => 'Frequently asked questions',
                'text' => 'Quick answers to the questions we hear most. If yours is not here, we are glad to help.',
            ],
            'questions' => [
                'items' => [
                    ['title' => 'How do I create an account?', 'body' => 'Choose “Register”, enter your details, then confirm your email address.'],
                    ['title' => 'Is there a free trial?', 'body' => 'Yes, you can try every feature free for 14 days.'],
                    ['title' => 'Do I need technical experience?', 'body' => 'No. Everything is explained step by step.'],
                    ['title' => 'How long does delivery take?', 'body' => 'Two to five working days, depending on your city. A tracking link is sent to you as soon as the order ships.'],
                    ['title' => 'Can I change the address after ordering?', 'body' => 'Yes, as long as the order has not shipped yet.'],
                    ['title' => 'Which payment methods are available?', 'body' => 'Bank cards, bank transfer and payment on delivery. Every online payment goes through an encrypted, trusted gateway.'],
                    ['title' => 'What is the return policy?', 'body' => 'You can return a product within 14 days, provided it is in its original condition.'],
                    ['title' => 'When do I get my money back?', 'body' => 'Within five to seven working days of the return reaching us.'],
                ],
            ],
            'help' => [
                'heading' => 'Still need help?',
                'intro' => 'Our team is ready to answer.',
                'items' => [
                    ['title' => 'Live chat', 'text' => 'Every day from 9 am to 9 pm'],
                    ['title' => 'Email', 'text' => 'We reply within one working day'],
                    ['title' => 'Phone', 'text' => 'Sunday to Thursday'],
                ],
            ],
        ],
        'thank-you' => [
            'name' => 'Thank you',
            'description' => 'A confirmation page after a form or an order, explaining what happens next.',
            'hero' => [
                'eyebrow' => 'Request received',
                'heading' => 'Thank you!',
                'text' => 'We have received your request and will be in touch shortly. A confirmation has been sent to your email.',
            ],
            'next' => [
                'heading' => 'What happens next?',
                'items' => [
                    ['title' => 'We review your request', 'text' => 'Usually within one working day.'],
                    ['title' => 'We contact you', 'text' => 'By phone or email to confirm the details.'],
                    ['title' => 'We get to work', 'text' => 'And keep you informed at every step.'],
                ],
            ],
            'meanwhile' => [
                'heading' => 'In the meantime',
                'items' => [
                    ['title' => 'Read our blog', 'text' => 'Articles and tips from our team.'],
                    ['title' => 'Find out more about us', 'text' => 'Our story and how we work.'],
                    ['title' => 'Common questions', 'text' => 'Quick answers to what people ask most.'],
                ],
            ],
            'buttons' => [
                'home' => 'Back to the home page',
                'contact' => 'Contact us',
            ],
        ],
    ],
];
