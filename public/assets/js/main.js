(function ($) {
    "use strict";

    // Spinner
    var spinner = function () {
        setTimeout(function () {
            if ($('#spinner').length > 0) {
                $('#spinner').removeClass('show');
            }
        }, 1);
    };
    spinner(0);

    document.querySelectorAll('.navbar .dropdown-toggle[data-bs-toggle="dropdown"]').forEach(function (toggle) {
        toggle.addEventListener('click', function (event) {
            if (window.matchMedia('(min-width: 992px)').matches) {
                return;
            }

            event.preventDefault();
            event.stopPropagation();

            document.querySelectorAll('.navbar .dropdown-toggle[data-bs-toggle="dropdown"]').forEach(function (otherToggle) {
                if (otherToggle === toggle) {
                    return;
                }

                var otherMenu = otherToggle.parentElement.querySelector('.dropdown-menu');
                if (otherMenu && otherMenu.classList.contains('show')) {
                    var otherDropdown = bootstrap.Dropdown.getInstance(otherToggle) || new bootstrap.Dropdown(otherToggle);
                    otherDropdown.hide();
                }
            });

            var dropdown = bootstrap.Dropdown.getInstance(toggle) || new bootstrap.Dropdown(toggle);
            dropdown.toggle();
        });
    });

    var navbarCollapse = document.getElementById('navbarCollapse');
    var navbarToggler = document.querySelector('.navbar-toggler[aria-controls="navbarCollapse"]');
    if (navbarCollapse && navbarToggler) {
        var collapse = bootstrap.Collapse.getInstance(navbarCollapse) || new bootstrap.Collapse(navbarCollapse, { toggle: false });

        navbarToggler.addEventListener('click', function (event) {
            event.preventDefault();
            collapse.toggle();
        });

        navbarCollapse.addEventListener('shown.bs.collapse', function () {
            navbarToggler.setAttribute('aria-expanded', 'true');
        });

        navbarCollapse.addEventListener('hidden.bs.collapse', function () {
            navbarToggler.setAttribute('aria-expanded', 'false');
        });

        navbarCollapse.addEventListener('hide.bs.collapse', function () {
            navbarCollapse.querySelectorAll('.dropdown-toggle[data-bs-toggle="dropdown"]').forEach(function (toggle) {
                var dropdown = bootstrap.Dropdown.getInstance(toggle);
                if (dropdown) {
                    dropdown.hide();
                }
            });
        });
    }

    
    // Initiate the wowjs
    new WOW().init();


    // Fixed Navbar
    $(window).scroll(function () {
        if ($(window).width() < 992) {
            if ($(this).scrollTop() > 45) {
                $('.fixed-top').addClass('bg-white shadow');
            } else {
                $('.fixed-top').removeClass('bg-white shadow');
            }
        } else {
            if ($(this).scrollTop() > 45) {
                $('.fixed-top').addClass('bg-white shadow').css('top', -45);
            } else {
                $('.fixed-top').removeClass('bg-white shadow').css('top', 0);
            }
        }
    });
    
    
   // Back to top button
   $(window).scroll(function () {
    if ($(this).scrollTop() > 300) {
        $('.back-to-top').fadeIn('slow');
    } else {
        $('.back-to-top').fadeOut('slow');
    }
    });
    $('.back-to-top').click(function () {
        $('html, body').animate({scrollTop: 0}, 1500, 'easeInOutExpo');
        return false;
    });


    // Testimonial carousel
    $(".testimonial-carousel").owlCarousel({
        autoplay: true,
        smartSpeed: 1500,
        dots: false,
        loop: true,
        margin: 25,
        nav : true,
        navText : [
            '<i class="bi bi-arrow-left"></i>',
            '<i class="bi bi-arrow-right"></i>'
        ],
        responsive: {
            0:{
                items:1
            },
            768:{
                items:1
            },
            992:{
                items:2
            },
            1200:{
                items:3
            }
        }
    });

})(jQuery);

