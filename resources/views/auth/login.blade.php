<!DOCTYPE html>
<html lang="en">

<head>

    <!-- Meta Tags -->
    <meta charset="utf-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Hitayu Holistic - Login</title>

    <!-- Favicon -->
    <link rel="shortcut icon" type="image/x-icon" href="{{ asset('favicon/favicon.ico') }}">
    <link rel="apple-touch-icon" sizes="180x180" href="{{ asset('favicon/apple-touch-icon.png') }}">

    <!-- CSS -->
    <link rel="stylesheet" href="{{ asset('assets/css/bootstrap.min.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/plugins/fontawesome/css/fontawesome.min.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/plugins/fontawesome/css/all.min.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/plugins/tabler-icons/tabler-icons.min.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/style.css') }}">

    <!-- Logo Styling -->
    <style>
        .login-logo img {
            max-width: 250px;
            max-height: 100px;
            width: auto;
            height: auto;
            object-fit: contain;
            display: block;
        }

        .login-logo {
            display: flex;
            justify-content: center;
            align-items: center;
            margin-bottom: 2rem;
        }
    </style>

</head>

<body class="account-page">

    <div id="global-loader">
        <div class="whirly-loader"></div>
    </div>

    <!-- Main Wrapper -->
    <div class="main-wrapper">
        <div class="account-content">
            <div class="login-wrapper bg-img">
                <div class="login-content authent-content">

                    <form method="POST" action="{{ route('login.store') }}">
                        @csrf

                        <div class="login-userset">

                            <div class="login-logo logo-normal">
                                @if (@$companySettings && @$companySettings->img)
                                    <img src="{{ asset('logo/' . @$companySettings->img) }}" alt="Company Logo">
                                @else
                                    <img src="{{ asset('assets/img/logo.png') }}" alt="Logo">
                                @endif
                            </div>

                            <a href="{{ url('/') }}" class="login-logo logo-white">
                                @if (@$companySettings && @$companySettings->img)
                                    <img src="{{ asset('logo/' . @$companySettings->img) }}" alt="Company Logo">
                                @else
                                    <img src="{{ asset('assets/img/logo.png') }}" alt="Logo">
                                @endif
                            </a>

                            <div class="login-userheading">
                                <h3>Sign In</h3>
                                <h4 class="fs-16">Access the Hitayu Holistic panel using your email and password.</h4>
                            </div>

                            <!-- Email -->
                            <div class="mb-3">
                                <label class="form-label">
                                    Email <span class="text-danger">*</span>
                                </label>
                                <div class="input-group">
                                    <input type="email" name="email" value="{{ old('email') }}"
                                        class="form-control border-end-0 @error('email') is-invalid @enderror" required>
                                    <span class="input-group-text border-start-0">
                                        <i class="ti ti-mail"></i>
                                    </span>
                                </div>
                                @error('email')
                                    <div class="text-danger mt-1">{{ $message }}</div>
                                @enderror
                            </div>

                            <!-- Password -->
                            <div class="mb-3">
                                <label class="form-label">
                                    Password <span class="text-danger">*</span>
                                </label>
                                <div class="pass-group">
                                    <input type="password" name="password"
                                        class="pass-input form-control @error('password') is-invalid @enderror"
                                        required>
                                    <span class="ti toggle-password ti-eye-off text-gray-9"></span>
                                </div>
                                @error('password')
                                    <div class="text-danger mt-1">{{ $message }}</div>
                                @enderror
                            </div>
                            <!-- Submit -->
                            <div class="form-login">
                                <button type="submit" class="btn btn-primary w-100">
                                    Sign In
                                </button>
                            </div>

                            <!-- Register -->
                            @if (Route::has('register'))
                                <div class="signinform">
                                    <h4>
                                        New on our platform?
                                        <a href="{{ route('register') }}" class="hover-a">
                                            Create an account
                                        </a>
                                    </h4>
                                </div>
                            @endif

                            <div class="my-4 d-flex justify-content-center align-items-center copyright-text">
                                <p>Copyright &copy; {{ date('Y') }} Clikzop Innovations</p>
                            </div>

                        </div>

                    </form>

                </div>
            </div>
        </div>
    </div>
    <!-- /Main Wrapper -->

    <!-- JS -->
    <script src="{{ asset('assets/js/jquery-3.7.1.min.js') }}"></script>
    <script src="{{ asset('assets/js/feather.min.js') }}"></script>
    <script src="{{ asset('assets/js/bootstrap.bundle.min.js') }}"></script>
    <script src="{{ asset('assets/js/script.js') }}"></script>

    <!-- Toastr CSS & JS -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/css/toastr.min.css">
    <script src="https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/js/toastr.min.js"></script>

    <script>
        $(document).ready(function() {
            toastr.options = {
                closeButton: true,
                debug: false,
                newestOnTop: false,
                progressBar: true,
                positionClass: "toast-top-right",
                preventDuplicates: false,
                onclick: null,
                showDuration: "300",
                hideDuration: "1000",
                timeOut: "5000",
                extendedTimeOut: "1000",
                showEasing: "swing",
                hideEasing: "linear",
                showMethod: "fadeIn",
                hideMethod: "fadeOut"
            };

            @if (session('success'))
                toastr.success("{{ session('success') }}");
            @endif

            @if (session('error'))
                toastr.error("{{ session('error') }}");
            @endif

            @if (session('warning'))
                toastr.warning("{{ session('warning') }}");
            @endif
        });
    </script>

</body>

</html>
