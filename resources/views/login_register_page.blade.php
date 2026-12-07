<!DOCTYPE html>
<html lang="en">

<head>
  @include('partials.favicon')
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="csrf-token" content="{{ csrf_token() }}">
  <title>SKEDYUL</title>
  @vite(['resources/css/app.css', 'resources/js/app.js'])
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/intl-tel-input@25.14.1/build/css/intlTelInput.css">
  <script defer src="https://cdn.jsdelivr.net/npm/intl-tel-input@25.14.1/build/js/intlTelInput.min.js"></script>
</head>

<body class="h-screen overflow-hidden font-sans" data-login-url="{{ route('login') }}"
  data-register-url="{{ route('register') }}"
  data-registration-options-url="{{ route('register.options') }}">

  {{-- ═══════════════════════════════════════════════════
       WRAPPER — full screen, side by side
  ════════════════════════════════════════════════════ --}}
  <div id="screen-login" class="flex min-h-screen">

    {{-- ═══════════════════════════════════════════════
         LEFT PANEL
    ════════════════════════════════════════════════ --}}
    <div id="auth-marketing-panel" class="relative flex flex-1 flex-col justify-center overflow-hidden px-14 py-16"
      style="background: linear-gradient(135deg, #0f172a 0%, #1e3a8a 60%, #1a2d5a 100%);">

      {{-- Background glow --}}
      <div class="pointer-events-none absolute inset-0"
        style="background: radial-gradient(ellipse at 20% 50%, rgba(37,99,235,.3) 0%, transparent 60%),
                              radial-gradient(ellipse at 80% 10%, rgba(8,145,178,.2) 0%, transparent 50%);">
      </div>

      {{-- Grid overlay --}}
      <div class="pointer-events-none absolute inset-0"
        style="background-image: linear-gradient(rgba(255,255,255,.03) 1px, transparent 1px),
                                    linear-gradient(90deg, rgba(255,255,255,.03) 1px, transparent 1px);
                  background-size: 40px 40px;">
      </div>

      {{-- Decorative circles --}}
      <div class="pointer-events-none absolute -top-20 -right-16 h-72 w-72 rounded-full border border-white/[.07] bg-white/[.04]"></div>
      <div class="pointer-events-none absolute bottom-16 right-20 h-44 w-44 rounded-full border border-white/[.07] bg-white/[.04]"></div>
      <div class="pointer-events-none absolute bottom-48 left-8 h-20 w-20 rounded-full border border-white/[.07] bg-white/[.04]"></div>

      {{-- Content --}}
      <div class="relative z-10 flex w-full flex-col items-center text-center">

        {{-- Logo --}}
        <div class="mb-1 text-5xl font-extrabold tracking-tight text-white leading-none">
          SKED<span class="text-blue-400">YUL</span>
        </div>

        {{-- Tagline --}}
        <div id="auth-tagline" class="mb-10 text-xs font-bold uppercase tracking-widest text-white/40">
          Faculty Scheduling System
        </div>

        {{-- Description --}}
        <p id="auth-description" class="mb-11 max-w-sm text-center text-[17px] leading-relaxed text-white/70">
          A <b class="font-bold text-white">smart, centralized platform</b> built for all college departments —
          effortlessly manage class schedules, plot subjects,
          detect conflicts, and balance workloads all in one place.
        </p>

        {{-- Feature list --}}
        <div id="auth-feature-list" class="flex w-full max-w-sm flex-col gap-3.5">

          <div class="flex items-center gap-3.5">
            <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-lg" style="background:#3C3489;">
              <i class="ti ti-calendar text-xl text-white"></i>
            </div>
            <div class="text-left">
              <div class="text-[13px] font-bold text-white">Automated Schedule Plotting</div>
              <div class="mt-0.5 text-[12px] text-white/40">Assign subjects to time slots with instant conflict detection</div>
            </div>
          </div>

          <div class="flex items-center gap-3.5">
            <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-lg" style="background:#3C3489;">
              <i class="ti ti-school text-xl text-white"></i>
            </div>
            <div class="text-left">
              <div class="text-[13px] font-bold text-white">Faculty Workload Monitoring</div>
              <div class="mt-0.5 text-[12px] text-white/40">Track teaching loads and prevent overloading in real time</div>
            </div>
          </div>

          <div class="flex items-center gap-3.5">
            <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-lg" style="background:#3C3489;">
              <i class="ti ti-building text-xl text-white"></i>
            </div>
            <div class="text-left">
              <div class="text-[13px] font-bold text-white">Room & Section Management</div>
              <div class="mt-0.5 text-[12px] text-white/40">Manage classrooms and sections across all programs</div>
            </div>
          </div>

          <div class="flex items-center gap-3.5">
            <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-lg" style="background:#3C3489;">
              <i class="ti ti-chart-bar text-xl text-white"></i>
            </div>
            <div class="text-left">
              <div class="text-[13px] font-bold text-white">Reports & Export</div>
              <div class="mt-0.5 text-[12px] text-white/40">Generate and download schedule reports in Word and Excel</div>
            </div>
          </div>

        </div>

        {{-- Department badge --}}
        <div id="auth-campus-badge" class="mt-10 w-full max-w-sm rounded-2xl border border-white/10 bg-white/[.06] px-6 py-4 text-center shadow-lg shadow-black/10 backdrop-blur-sm">
          <div class="text-[10px] font-bold leading-snug tracking-[0.22em] text-blue-200/80">
            DEVELOPED AT
          </div>
          <p class="mt-2 text-[11px] font-semibold leading-relaxed text-white/90">
            College of Computer, Information and Communications Technology
          </p>
          <p class="mt-1 text-[10px] tracking-wide text-white/55">
            Cebu Technological University - Main Campus
          </p>
        </div>

      </div>
    </div>

    {{-- ═══════════════════════════════════════════════
         RIGHT PANEL — login form
    ════════════════════════════════════════════════ --}}
    <div id="auth-panel" class="flex {{ ($showRegister ?? false) ? 'w-[760px]' : 'w-[600px]' }} shrink-0 items-center justify-center bg-slate-50 px-10 py-12 transition-[width] duration-200">

      {{-- Card --}}
      <div id="login-view" class="w-full animate-[fadeUp_.6s_ease]" @if(($showRegister ?? false) || session('registration_submitted')) hidden @endif>

        {{-- Logo text --}}
        <div class="mb-4 text-5xl font-extrabold tracking-tight text-gray-400 leading-none">
          LOG<span class="text-blue-400">IN</span>
        </div>

        <div class="mb-1.5 text-[26px] font-extrabold tracking-tight text-slate-900">
          Welcome back!
        </div>
        <div class="mb-9 text-sm text-slate-500">
          Sign in to your SKEDYUL account to continue.
        </div>

        {{-- ── FORM ── --}}
        <form method="POST" action="{{ route('login.authenticate') }}">
          @csrf

          {{-- Error --}}
          @if(session('error'))
          <div class="mb-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
            {{ session('error') }}
          </div>
          @endif
          <div data-passkey-login-error role="alert" aria-live="assertive" hidden class="mb-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700"></div>

          {{-- Email --}}
          <div class="mb-4">
            <label class="mb-2 block text-[11px] font-bold uppercase tracking-[.8px] text-slate-500">
              Email Address <span class="text-red-500" aria-hidden="true">*</span>
            </label>
            <input
              type="email"
              name="email"
              value="{{ old('email') }}"
              placeholder="Enter your email address"
              required
              class="w-full rounded-[10px] border border-slate-200 bg-white px-3.5 py-3 text-sm text-slate-900 placeholder-slate-400 outline-none transition focus:border-blue-600 focus:ring-[3px] focus:ring-blue-600/10">
            @error('email')
            <div class="mt-1 text-xs text-red-500">{{ $message }}</div>
            @enderror
          </div>

          {{-- Password --}}
          <div class="mb-8">
            <label class="mb-2 block text-[11px] font-bold uppercase tracking-[.8px] text-slate-500">
              Password <span class="text-red-500" aria-hidden="true">*</span>
            </label>
            <div class="relative">
              <input id="login-password" type="password" name="password" placeholder="Enter your password" required
                class="w-full rounded-[10px] border border-slate-200 bg-white px-3.5 py-3 pr-12 text-sm text-slate-900 placeholder-slate-400 outline-none transition focus:border-blue-600 focus:ring-[3px] focus:ring-blue-600/10">
              <button type="button" data-password-toggle data-target="login-password" aria-label="Show password" title="Show password" class="absolute inset-y-0 right-0 flex w-11 items-center justify-center text-slate-400 hover:text-blue-600">
                <svg viewBox="0 0 24 24" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                  <path d="M2.5 12s3.4-6 9.5-6 9.5 6 9.5 6-3.4 6-9.5 6-9.5-6-9.5-6Z" />
                  <circle cx="12" cy="12" r="2.6" />
                  <path data-eye-slash class="hidden" d="m4 4 16 16" />
                </svg>
              </button>
            </div>
            @error('password')
            <div class="mt-1 text-xs text-red-500">{{ $message }}</div>
            @enderror
            <div class="mt-2 text-right">
              <button type="button" onclick="openForgotPasswordSupport()" class="text-sm font-semibold text-blue-600 hover:text-blue-700 hover:underline">Forgot password?</button>
            </div>
          </div>

          <div class="mb-5">
            @if(!empty($recaptchaSiteKey))
            <div class="g-recaptcha" data-sitekey="{{ $recaptchaSiteKey }}"></div>
            @else
            <p class="text-xs text-red-600">reCAPTCHA is not configured. Add the Google reCAPTCHA keys to the application environment.</p>
            @endif
            @error('g-recaptcha-response')<div class="mt-1 text-xs text-red-500">{{ $message }}</div>@enderror
          </div>

          {{-- Submit --}}
          <button
            type="submit"
            class="flex w-full items-center justify-center gap-2 rounded-[10px] bg-blue-600 py-3.5 text-[15px] font-bold text-white transition hover:-translate-y-px hover:bg-blue-700 hover:shadow-[0_8px_24px_rgba(37,99,235,.3)] active:translate-y-0">
            <i class="ti ti-login"></i>
            Sign In
          </button>

          <div class="my-4 flex items-center gap-3 text-[11px] font-semibold uppercase tracking-wider text-slate-400" aria-hidden="true">
            <span class="h-px flex-1 bg-slate-200"></span><span>or</span><span class="h-px flex-1 bg-slate-200"></span>
          </div>

          <button type="button" data-passkey-login data-options-url="{{ route('passkeys.authentication.options') }}" data-verify-url="{{ route('passkeys.authentication.verify') }}" disabled
            class="flex w-full items-center justify-center gap-2 rounded-[10px] border border-slate-200 bg-white py-3.5 text-[15px] font-bold text-slate-700 transition hover:border-blue-300 hover:bg-blue-50 disabled:cursor-not-allowed disabled:opacity-50">
            <svg viewBox="0 0 24 24" class="h-5 w-5 text-blue-600" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
              <path d="M12 3c-4.4 0-7.5 3.4-7.5 7.7 0 3.1 1.1 5.9 2.7 8.3M12 6.2c-2.7 0-4.6 2-4.6 4.8 0 2.2.6 4.2 1.7 6.1M12 9c-1.1 0-1.8.8-1.8 2.1 0 1.4.3 2.7.9 3.9m2.9 3.1c2.5-2 3.8-5.2 3.8-9.1 0-2.8-1.5-4.8-3.8-4.8m-1 5.1c0 2.8.4 4.6 1.4 6.1m4.3-10.3c.8 1.1 1.2 2.4 1.2 4 0 3.5-.8 6.5-2.5 8.7" stroke-linecap="round" stroke-linejoin="round" />
            </svg>
            Sign in with a passkey
          </button>


          <p data-passkey-status aria-live="polite" class="mt-4 rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs leading-relaxed text-slate-500">
            Checking passkey support…
          </p>
          <p data-passkey-result role="status" aria-live="polite" class="mt-2 text-center text-xs text-slate-600"></p>
        </form>

        {{-- ═══════════════════════════════════════════════
         Register Form
    ════════════════════════════════════════════════ --}}
        <div class="mt-4 text-center text-sm text-slate-500">
          Don’t have an account?
          <a href="{{ route('register') }}" data-auth-view="register" class="font-bold text-blue-600 hover:text-blue-700">Create Account</a>
        </div>

      </div>


      <!-- Register Submitted Show Message -->
      @if(session('registration_submitted'))
      <div id="registration-success" class="w-full max-w-md animate-[fadeUp_.6s_ease] text-center" role="status" aria-live="polite">
        <div class="mb-3 text-5xl font-extrabold tracking-tight text-gray-400 leading-none">
          THANK YOU <span class="text-blue-500">FOR REGISTERING!</span>
        </div>
        <div class="mx-auto mb-4 flex h-20 w-20 items-center justify-center rounded-2xl bg-blue-50 text-5xl" aria-hidden="true">🎉</div>
        <p class="mx-auto mb-2 max-w-sm text-sm font-semibold leading-relaxed text-slate-700">
          Your faculty account request and ID photo have been received for review.
        </p>
        <p class="mx-auto mb-6 max-w-sm text-sm leading-relaxed text-slate-500">
          An administrator will review your details. We will contact you by email once your account is approved.
          Thank you for your patience and for using SKEDYUL for class scheduling.
        </p>
        <a href="{{ route('login') }}" class="inline-flex items-center justify-center rounded-lg bg-blue-600 px-6 py-3 text-sm font-bold text-white transition hover:bg-blue-700">
          Back to Log In
        </a>
      </div>
      @endif

      <div id="register-view" class="w-full max-w-[680px] animate-[fadeUp_.6s_ease]" @unless($showRegister ?? false) hidden @endunless>
        <div class="mb-2 text-5xl font-extrabold tracking-tight text-gray-400 leading-none">REGIS<span class="text-blue-500">TER</span></div>
        <p class="mb-5 text-xs font-semibold leading-relaxed text-slate-600">Create a faculty account. Complete the same faculty information used in Admin User Accounts.</p>

        @if($errors->any())
        <div class="mb-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-xs text-red-700">{{ $errors->first() }}</div>
        @endif

        <form method="POST" action="{{ route('register.store') }}" id="register-form" enctype="multipart/form-data">
          @csrf
          <div class="mb-2 text-[10px] font-extrabold uppercase tracking-wider text-slate-500">Account Information</div>
          <div class="grid grid-cols-2 gap-x-3 gap-y-2.5">
            <div class="col-span-2 grid gap-x-3" style="grid-template-columns:minmax(0,1.2fr) minmax(0,1fr) 5rem;">
              <div>
                <label class="mb-1 block text-[10px] font-bold uppercase text-slate-700">First Name <span class="text-red-500" aria-hidden="true">*</span></label>
                <input name="usr_first_name" value="{{ old('usr_first_name') }}" required class="w-full rounded-md border border-slate-200 bg-white px-2.5 py-2 text-xs outline-none focus:border-blue-600 capitalize" style="text-transform:capitalize;" autocomplete="given-name">
                @error('usr_first_name')<p class="mt-1 text-[10px] text-red-600">{{ $message }}</p>@enderror
              </div>
              <div>
                <label for="register-middle-name" class="mb-1 block text-[10px] font-bold uppercase text-slate-700">Middle Name</label>
                <input id="register-middle-name" name="usr_middle_name" value="{{ old('usr_middle_name') }}" class="w-full min-w-0 rounded-md border border-slate-200 bg-white px-2.5 py-2 text-xs outline-none focus:border-blue-600 capitalize" style="text-transform:capitalize;" autocomplete="additional-name">
              </div>
              <div>
                <label for="register-suffix" class="mb-1 block text-[10px] font-bold uppercase text-slate-700">Suffix</label>
                <input id="register-suffix" name="usr_suffix" value="{{ old('usr_suffix') }}" placeholder="Jr., III" class="w-full min-w-0 rounded-md border border-slate-200 bg-white px-2 py-2 text-xs outline-none focus:border-blue-600">
              </div>
            </div>

            <div>
              <label class="mb-1 block text-[10px] font-bold uppercase text-slate-700">Last Name <span class="text-red-500" aria-hidden="true">*</span></label>
              <input name="usr_last_name" value="{{ old('usr_last_name') }}" required class="w-full rounded-md border border-slate-200 bg-white px-2.5 py-2 text-xs outline-none focus:border-blue-600 capitalize" style="text-transform:capitalize;" autocomplete="family-name">@error('usr_last_name')<p class="mt-1 text-[10px] text-red-600">{{ $message }}</p>@enderror
            </div>

            <div>
              <label class="mb-1 block text-[10px] font-bold uppercase text-slate-700">Employee ID No. <span class="text-red-500" aria-hidden="true">*</span></label>
              <input name="usr_employee_id" value="{{ old('usr_employee_id') }}" placeholder="e.g. 2026-00123" required class="w-full rounded-md border border-slate-200 bg-white px-2.5 py-2 text-xs outline-none focus:border-blue-600">@error('usr_employee_id')<p class="mt-1 text-[10px] text-red-600">{{ $message }}</p>@enderror
            </div>

            <div class="col-span-2">
              <div class="mb-1 flex items-center justify-between">
                <label class="text-[10px] font-bold uppercase text-slate-700">Gmail Address <span class="text-red-500" aria-hidden="true">*</span></label>
                <span class="rounded-full bg-indigo-50 px-2 py-0.5 text-[9px] font-extrabold uppercase tracking-wide text-indigo-700">Faculty Role</span>
              </div>
              <input type="email" name="usr_email" value="{{ old('usr_email') }}" required autocomplete="email" class="w-full rounded-md border border-slate-200 bg-white px-2.5 py-2 text-xs outline-none focus:border-blue-600">@error('usr_email')<p class="mt-1 text-[10px] text-red-600">{{ $message }}</p>@enderror
            </div>

            <div>
              <label class="mb-1 block text-[10px] font-bold uppercase text-slate-700">Password <span class="text-red-500" aria-hidden="true">*</span></label>
              <div class="relative">
                <input id="register-password" type="password" name="password" required minlength="8" autocomplete="new-password" class="w-full rounded-md border border-slate-200 bg-white px-2.5 py-2 pr-10 text-xs outline-none focus:border-blue-600">
                <button type="button" data-password-toggle data-target="register-password" aria-label="Show password" title="Show password" class="absolute inset-y-0 right-0 flex w-9 items-center justify-center text-slate-400 hover:text-blue-600"><svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                    <path d="M2.5 12s3.4-6 9.5-6 9.5 6 9.5 6-3.4 6-9.5 6-9.5-6-9.5-6Z" />
                    <circle cx="12" cy="12" r="2.6" />
                    <path data-eye-slash class="hidden" d="m4 4 16 16" />
                  </svg></button>
              </div>
              @error('password')<p class="mt-1 text-[10px] text-red-600">{{ $message }}</p>@enderror
            </div>

            <div>
              <label class="mb-1 block text-[10px] font-bold uppercase text-slate-700">Confirm Password <span class="text-red-500" aria-hidden="true">*</span></label>
              <div class="relative">
                <input id="confirm-password" type="password" name="password_confirmation" required minlength="8" autocomplete="new-password" class="w-full rounded-md border border-slate-200 bg-white px-2.5 py-2 pr-10 text-xs outline-none focus:border-blue-600">
                <button type="button" data-password-toggle data-target="confirm-password" aria-label="Show confirm password" title="Show confirm password" class="absolute inset-y-0 right-0 flex w-9 items-center justify-center text-slate-400 hover:text-blue-600"><svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                    <path d="M2.5 12s3.4-6 9.5-6 9.5 6 9.5 6-3.4 6-9.5 6-9.5-6-9.5-6Z" />
                    <circle cx="12" cy="12" r="2.6" />
                    <path data-eye-slash class="hidden" d="m4 4 16 16" />
                  </svg></button>
              </div>
              <p id="password-match" class="mt-1 min-h-3 text-[10px]" aria-live="polite">
              </p>
            </div>

            <div class="col-span-2 mt-1 border-t border-slate-200 pt-2 text-[10px] font-extrabold uppercase tracking-wider text-slate-500">Personal and Faculty Information</div>
            <div>
              <label class="mb-1 block text-[10px] font-bold uppercase text-slate-700">Gender <span class="text-red-500" aria-hidden="true">*</span></label>
              <select name="usr_gender" required class="w-full rounded-md border border-slate-200 bg-white px-2.5 py-2 text-xs">
                <option value="">Select</option>@foreach(['Male','Female','Other'] as $value)<option value="{{ $value }}" @selected(old('usr_gender')===$value)>{{ $value }}</option>@endforeach
              </select>
            </div>

            <div>
              <label class="mb-1 block text-[10px] font-bold uppercase text-slate-700">Civil Status</label>
              <select name="usr_civil_status" class="w-full rounded-md border border-slate-200 bg-white px-2.5 py-2 text-xs">
                <option value="">Select</option>@foreach(['Single','Married','Widowed','Separated'] as $value)<option value="{{ $value }}" @selected(old('usr_civil_status')===$value)>{{ $value }}</option>@endforeach
              </select>
            </div>

            <div>
              <label for="register-dob" class="mb-1 block text-[10px] font-bold uppercase text-slate-700">Date of Birth <span class="text-red-500" aria-hidden="true">*</span></label>
              <input id="register-dob" type="date" name="usr_dob" value="{{ old('usr_dob') }}" min="1950-01-01" max="{{ now()->subDay()->toDateString() }}" required class="w-full rounded-md border border-slate-200 bg-white px-2.5 py-2 text-xs">
              @error('usr_dob')<p class="mt-1 text-[10px] text-red-600">{{ $message }}</p>@enderror
            </div>

            <div>
              <label class="mb-1 block text-[10px] font-bold uppercase text-slate-700">Nationality <span class="text-red-500" aria-hidden="true">*</span></label>
              <input name="usr_nationality" value="{{ old('usr_nationality', 'Filipino') }}" required class="w-full rounded-md border border-slate-200 bg-white px-2.5 py-2 text-xs">
            </div>

            <div>
              <label class="mb-1 block text-[10px] font-bold uppercase text-slate-700">Rank / Title <span class="text-red-500" aria-hidden="true">*</span></label>
              <select name="usr_rank_title" required class="w-full rounded-md border border-slate-200 bg-white px-2.5 py-2 text-xs">
                <option value="">Select rank</option>@foreach(['Instructor','Instructor I','Instructor II','Instructor III','Assistant Professor I','Assistant Professor II','Assistant Professor III','Assistant Professor IV','Associate Professor I','Associate Professor II','Associate Professor III','Associate Professor IV','Associate Professor V','Professor I','Professor II','Professor III','Professor IV','Professor V','Professor IV','University Professor'] as $value)<option value="{{ $value }}" @selected(old('usr_rank_title')===$value)>{{ $value }}</option>@endforeach
              </select>
            </div>

            <div>
              <label class="mb-1 block text-[10px] font-bold uppercase text-slate-700">Employment Type <span class="text-red-500" aria-hidden="true">*</span></label>
              <select name="employment_type" required class="w-full rounded-md border border-slate-200 bg-white px-2.5 py-2 text-xs">
                <option value="full_time" @selected(old('employment_type','full_time')==='full_time' )>Full-time</option>
                <option value="part_time" @selected(old('employment_type')==='part_time' )>Part-time</option>
              </select>
            </div>

            <div>
              <label class="mb-1 block text-[10px] font-bold uppercase text-slate-700">Designation (Optional)</label>
              <select id="register-special-position" name="special_position" class="w-full rounded-md border border-slate-200 bg-white px-2.5 py-2 text-xs">
                <option value="">None</option>
                @foreach(\App\Models\Designation::orderBy('name')->get() as $d)
                <option value="{{ $d->name }}" data-max-hours="{{ $d->day_cap }}" @selected(old('special_position')===$d->name)>{{ $d->name }}</option>
                @endforeach
              </select>
              <p id="register-special-position-cap" class="mt-1 text-[10px] text-slate-500">Select a position only if it applies to you.</p>
              @error('special_position')<p class="mt-1 text-[10px] text-red-600">{{ $message }}</p>@enderror
            </div>

            <div class="col-span-2">
              <label for="faculty-id-photo" class="mb-1 block text-[10px] font-bold uppercase text-slate-700">Faculty ID Photo (for verification) <span class="text-red-500" aria-hidden="true">*</span></label>
              <input
                id="faculty-id-photo"
                type="file"
                name="faculty_id_photo"
                accept="image/jpeg,image/png,image/webp"
                required
                class="block w-full cursor-pointer rounded-md border border-slate-200 bg-white text-xs text-slate-600 file:mr-3 file:cursor-pointer file:border-0 file:bg-indigo-600 file:px-4 file:py-3 file:text-xs file:font-bold file:text-white hover:file:bg-indigo-700">
              <p class="mt-1 text-[10px] text-slate-500">Upload a clear JPG, PNG, or WebP image. Maximum file size: 5 MB.</p>
              @error('faculty_id_photo')<p class="mt-1 text-[10px] text-red-600">{{ $message }}</p>@enderror
            </div>

            <div class="col-span-2">
              <div class="mb-1 flex items-center justify-between">
                <label for="register-phone" class="text-[10px] font-bold uppercase text-slate-700">Phone Number <span class="text-red-500" aria-hidden="true">*</span></label>
                <span class="rounded-full bg-indigo-50 px-2 py-0.5 text-[9px] font-extrabold uppercase tracking-wide text-indigo-700">Faculty Role</span>
              </div>
              <input id="register-phone" type="tel" inputmode="tel" autocomplete="tel" placeholder="Phone Number" required class="w-full rounded-md border border-slate-200 bg-white px-2.5 py-2 text-xs">
              <input type="hidden" name="role_phone_number" id="register-phone-full" value="{{ old('role_phone_number') }}">
              @error('role_phone_number')<p class="mt-1 text-[10px] text-red-600">{{ $message }}</p>@enderror
            </div>

            <div>
              <label class="mb-1 block text-[10px] font-bold uppercase text-slate-700">Office Address</label>
              <input name="role_address" value="{{ old('role_address') }}" placeholder="Cebu City" class="w-full rounded-md border border-slate-200 bg-white px-2.5 py-2 text-xs">
              @error('role_address')<p class="mt-1 text-[10px] text-red-600">{{ $message }}</p>@enderror
            </div>

            <div>
              <label class="mb-1 block text-[10px] font-bold uppercase text-slate-700">College <span class="text-red-500" aria-hidden="true">*</span></label>
              <select id="register-college" name="college_id" data-old-value="{{ old('college_id') }}" required class="w-full rounded-md border border-slate-200 bg-white px-2.5 py-2 text-xs">
                <option value="">Select college</option>@foreach(($colleges ?? []) as $college)<option value="{{ $college->college_id }}" @selected(old('college_id')===$college->college_id)>{{ $college->college_name }} ({{ $college->college_code }})</option>@endforeach
              </select>@error('college_id')<p class="mt-1 text-[10px] text-red-600">{{ $message }}</p>@enderror
            </div>

            <div>
              <label class="mb-1 block text-[10px] font-bold uppercase text-slate-700">Department<span class="text-red-500" aria-hidden="true">*</span></label>
              <select id="register-department" name="dept_id" data-old-value="{{ old('dept_id') }}" required class="w-full rounded-md border border-slate-200 bg-white px-2.5 py-2 text-xs">
                <option value="">Select Departments</option>@foreach(($departments ?? []) as $department)<option value="{{ $department->dept_id }}" data-college="{{ $department->dept_college_id }}" @selected(old('dept_id')===$department->dept_id)>{{ $department->dept_name }} ({{ $department->dept_code }})</option>@endforeach
              </select>@error('dept_id')<p class="mt-1 text-[10px] text-red-600">{{ $message }}</p>@enderror
            </div>

            <div class="col-span-2 rounded-md bg-indigo-50 px-3 py-2 text-[10px] leading-relaxed text-indigo-800">Your account will remain pending until an administrator reviews your information and faculty ID photo.</div>
            <div class="col-span-2">
              @if(!empty($recaptchaSiteKey))
              <div class="g-recaptcha" data-sitekey="{{ $recaptchaSiteKey }}"></div>
              @else
              <p class="text-[10px] text-red-600">reCAPTCHA is not configured. Add the Google reCAPTCHA keys to the application environment.</p>
              @endif
              @error('g-recaptcha-response')<p class="mt-1 text-[10px] text-red-600">{{ $message }}</p>@enderror
            </div>
          </div>
          <p id="register-draft-status" class="mt-4 text-center text-[10px] text-slate-500" aria-live="polite">Your form details auto-save on this browser. Password and ID photo must be entered again after a refresh.</p>
          <button id="register-submit" type="submit" class="mx-auto mt-5 block rounded-lg bg-blue-600 px-7 py-3 text-xs font-bold text-white transition hover:bg-blue-700">Create Account</button>
        </form>

        <div class="mt-4 text-center text-xs text-slate-500">Already have an account? <a href="{{ route('login') }}" data-auth-view="login" class="font-bold text-blue-600 hover:text-blue-700">Sign In</a></div>
        <div class="mt-4 text-center text-[10px] text-slate-400">CCICT · Cebu Technological University — Main Campus</div>
      </div>
    </div>

  </div>

  <div id="forgot-password-modal" class="fixed inset-0 z-[100] hidden items-center justify-center bg-slate-950/60 p-4" role="dialog" aria-modal="true" aria-labelledby="forgot-password-title" onclick="if(event.target === this) closeForgotPasswordSupport()">
    <div class="w-full max-w-md rounded-2xl bg-white p-6 shadow-2xl">
      <div class="mb-2 flex items-start justify-between gap-4">
        <div>
          <h2 id="forgot-password-title" class="text-xl font-bold text-slate-900">Password reset help</h2>
          <p class="mt-1 text-sm text-slate-500">Send your details to SKEDYUL support for account verification.</p>
        </div>
        <button type="button" onclick="closeForgotPasswordSupport()" class="rounded-lg px-2 text-xl text-slate-400 hover:bg-slate-100" aria-label="Close">&times;</button>
      </div>
      <form id="forgot-password-support-form" class="mt-5 space-y-4" onsubmit="sendForgotPasswordSupport(event)">
        <label class="block text-sm font-semibold text-slate-700">Full name
          <input id="forgot-support-name" type="text" autocomplete="name" required class="mt-1 w-full rounded-lg border border-slate-200 px-3 py-2.5 font-normal outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100" placeholder="Your full name">
        </label>
        <label class="block text-sm font-semibold text-slate-700">Employee ID
          <input id="forgot-support-employee-id" type="text" required class="mt-1 w-full rounded-lg border border-slate-200 px-3 py-2.5 font-normal outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100" placeholder="Your Employee ID">
        </label>
        <label class="block text-sm font-semibold text-slate-700">Account email
          <input id="forgot-support-email" type="email" autocomplete="email" required class="mt-1 w-full rounded-lg border border-slate-200 px-3 py-2.5 font-normal outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100" placeholder="Email used for your SKEDYUL account">
        </label>
        <p class="text-xs leading-relaxed text-slate-500">This opens a Gmail draft addressed to <strong>skedyul.official@gmail.com</strong>. <strong class="text-red-700">REQUIRED: Attach a clear photo of your ID</strong> so support can verify your account and help reset your password.</p>
        <div class="flex justify-end gap-2 pt-1">
          <button type="button" onclick="closeForgotPasswordSupport()" class="rounded-lg bg-slate-100 px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-200">Cancel</button>
          <button type="submit" class="rounded-lg bg-blue-600 px-4 py-2.5 text-sm font-bold text-white hover:bg-blue-700">Open Gmail</button>
        </div>
      </form>
    </div>
  </div>

  <script>
    function openForgotPasswordSupport() {
      const modal = document.getElementById('forgot-password-modal');
      const loginEmail = document.querySelector('#login-view input[name="email"]');
      const supportEmail = document.getElementById('forgot-support-email');
      if (loginEmail && loginEmail.value && !supportEmail.value) supportEmail.value = loginEmail.value;
      modal.classList.remove('hidden');
      modal.classList.add('flex');
      document.getElementById('forgot-support-name').focus();
    }

    function closeForgotPasswordSupport() {
      const modal = document.getElementById('forgot-password-modal');
      modal.classList.add('hidden');
      modal.classList.remove('flex');
    }

    function sendForgotPasswordSupport(event) {
      event.preventDefault();
      const name = document.getElementById('forgot-support-name').value.trim();
      const employeeId = document.getElementById('forgot-support-employee-id').value.trim();
      const email = document.getElementById('forgot-support-email').value.trim();
      const subject = 'SKEDYUL password reset help';
      const body = [
        'Hello SKEDYUL Support,', '',
        'I need help resetting my SKEDYUL password.', '',
        'Full name: ' + name,
        'Employee ID: ' + employeeId,
        'SKEDYUL account email: ' + email, '',
        'Please verify my account and let me know the next steps.', '',
        '*** REQUIRED: ATTACH A CLEAR PHOTO OF YOUR ID FOR VERIFICATION ***'
      ].join('\n');
      const gmailUrl = 'https://mail.google.com/mail/?view=cm&fs=1&to=' + encodeURIComponent('skedyul.official@gmail.com') + '&su=' + encodeURIComponent(subject) + '&body=' + encodeURIComponent(body);
      window.open(gmailUrl, '_blank', 'noopener,noreferrer');
      closeForgotPasswordSupport();
    }

    document.addEventListener('keydown', function(event) {
      if (event.key === 'Escape') closeForgotPasswordSupport();
    });
  </script>

  {{-- Fade-up animation --}}
  <style>
    html,
    body {
      height: 100%;
    }

    body {
      height: 100dvh;
      overflow: hidden;
    }

    #screen-login {
      height: 100dvh;
      min-height: 0;
      overflow: hidden;
    }

    #auth-marketing-panel {
      min-width: 0;
    }

    #auth-panel {
      height: 100dvh;
      min-height: 0;
      overflow-y: auto;
      overscroll-behavior-y: contain;
    }

    #auth-panel> :not([hidden]) {
      margin-block: auto;
    }

    @keyframes fadeUp {
      from {
        opacity: 0;
        transform: translateY(16px);
      }

      to {
        opacity: 1;
        transform: translateY(0);
      }
    }

    @media (max-width: 900px) {
      body {
        height: 100dvh;
        min-height: 0;
        overflow: hidden;
      }

      #screen-login {
        height: 100dvh;
        min-height: 0;
        flex-direction: column;
      }

      #auth-panel {
        width: 100% !important;
        min-width: 0;
        height: auto;
        min-height: 0;
        flex: 1 1 0%;
        padding: 1.5rem 1.25rem;
      }

      #auth-marketing-panel {
        height: 105px;
        min-height: 105px;
        flex: 0 0 105px;
        padding: 1.25rem 1rem;
        align-items: center;
      }

      #auth-description,
      #auth-feature-list,
      #auth-campus-badge {
        display: none;
      }

      #auth-marketing-panel .text-5xl {
        font-size: 2rem;
      }

      #auth-tagline {
        margin-bottom: 0;
        font-size: 9px;
      }

      #login-view,
      #register-view {
        max-width: 100%;
      }

      #login-view {
        max-width: 460px;
        margin: 0 auto;
      }

      #register-view {
        width: 100%;
        max-width: 680px;
        margin: 0 auto;
      }
    }

    @media (max-width: 520px) {
      #auth-marketing-panel {
        height: 88px;
        min-height: 88px;
        flex-basis: 88px;
        padding: 1rem;
      }

      #auth-panel {
        height: auto;
        min-height: 0;
        align-items: flex-start;
        padding: 1.25rem 1rem;
      }

      #login-view>.text-5xl,
      #register-view>.text-5xl {
        font-size: 2.25rem;
      }

      #register-view .grid-cols-2 {
        grid-template-columns: minmax(0, 1fr);
        gap: .75rem;
      }

      #register-view .col-span-2 {
        grid-column: auto;
      }

      #register-view input:not([type="file"]),
      #register-view select {
        min-height: 42px;
        font-size: 14px;
      }

      #login-view input {
        min-height: 46px;
      }

      #login-view>.mb-9 {
        margin-bottom: 1.5rem;
      }
    }

    #register-view .iti {
      width: 100%;
    }

    #register-view .iti input {
      width: 100%;
    }

    #register-view .iti__country-list {
      z-index: 70;
    }

    #register-view .register-phone-fallback {
      display: flex;
      width: 100%;
    }

    #register-view .register-phone-fallback select {
      max-width: 48%;
      border: 1px solid #e2e8f0;
      border-radius: .375rem 0 0 .375rem;
      background: white;
      padding: .5rem .35rem;
      font-size: .75rem;
    }

    #register-view .register-phone-fallback input {
      min-width: 0;
      flex: 1;
      border-radius: 0 .375rem .375rem 0;
    }
  </style>
  <script src="{{ asset('js/index.js') }}" defer></script>
  @if(!empty($recaptchaSiteKey))
  <script src="https://www.google.com/recaptcha/api.js" async defer></script>
  @endif

</body>

</html>
