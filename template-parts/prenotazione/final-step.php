<div class="container">
    <div class="row justify-content-center">
        <div class="col-12 col-lg-10">
        <div class="cmp-hero booking-confirmation-card">
            <section class="it-hero-wrapper bg-white align-items-start">
            <div class="it-hero-text-wrapper pt-0 ps-0 pb-40">
                <div class="categoryicon-top d-flex">
                <svg class="icon icon-success mr-10 icon-sm mb-1" aria-hidden="true">
                    <use
                    href="#it-check-circle"
                    ></use>
                </svg>
                <h1 id="booking-result-title" class="text-black hero-title" data-element="page-name">
                    Appuntamento confermato
                </h1>
                </div>

                <p class="titillium hero-text">
                <span id="booking-result-intro">L’appuntamento è fissato per</span> <strong id="date-recap"></strong>
                <br /><span id="booking-result-mail">Riepilogo della richiesta per l’e-mail:</span><br />
                <strong id="email-recap"></strong>
                </p><div id="booking-pending-info" hidden><p><strong>Codice prenotazione: <span id="booking-result-ticket"></span></strong></p><p>Attendi la conferma del Comune prima di recarti in ufficio. Riceverai una comunicazione con l’esito.</p><a class="btn btn-outline-primary" href="#psr-case-area-title" onclick="var b=document.getElementById('psr-case-area-toggle');if(b&&b.getAttribute('aria-expanded')==='false')b.click();">Consulta i miei appuntamenti</a></div><p class="mb-0">
                </p>
            </div>
            </section>
        </div>
        </div>
    </div>
    <hr class="d-none d-lg-block mb-40" />
</div>

<div class="container">
    <div class="row mb-4 mt-lg-4 booking-confirmation-details">
        <div class="d-none d-sm-none d-lg-block col-lg-3">
            <div class="cmp-navscroll sticky-top" aria-labelledby="accordion-title-one">
                <nav class="navbar it-navscroll-wrapper navbar-expand-lg" aria-label="Indice della pagina" data-bs-navscroll>
                    <div class="navbar-custom" id="navbarNavProgress">
                        <div class="menu-wrapper">
                            <div class="link-list-wrapper">
                                <div class="accordion">
                                    <div class="accordion-item">
                                        <span class="accordion-header" id="accordion-title-one">
                                            <button class="accordion-button pb-10 px-3 text-uppercase" type="button" data-bs-toggle="collapse" data-bs-target="#collapse-one" aria-expanded="true" aria-controls="collapse-one">
                                            Indice della pagina
                                            <svg class="icon icon-xs right">
                                                <use xlink:href="#it-expand"></use>
                                            </svg>
                                            </button>
                                        </span>
                                        <div class="progress">
                                            <div class="progress-bar it-navscroll-progressbar" role="progressbar" aria-valuenow="0" aria-valuemin="0" aria-valuemax="100"></div>
                                        </div>
                                        <div id="collapse-one" class="accordion-collapse collapse show" role="region" aria-labelledby="accordion-title-one">
                                            <div class="accordion-body">
                                                <ul class="link-list" data-element="page-index">
                                                    <li class="nav-item">
                                                        <a class="nav-link" href="#needed">
                                                            <span class="title-medium">Cosa serve</span>
                                                        </a>
                                                    </li>
                                                    <li class="nav-item">
                                                        <a class="nav-link" href="#address">
                                                            <span class="title-medium">Indirizzo</span>
                                                        </a>
                                                    </li>
                                                    <li class="nav-item">
                                                        <a class="nav-link" href="#calendar">
                                                            <span class="title-medium">Aggiungi al tuo calendario</span>
                                                        </a>
                                                    </li>
                                                </ul>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </nav>
            </div>
        </div>

        <div class="col-12 col-lg-8 offset-lg-1">
        <div class="cmp-card mb-50">
            <div class="card has-bkg-primary-grey p-3">
                <div class="card-header border-0 p-0 mb-lg-30">
                    <div class="d-flex">
                        <h2 class="title-xxlarge mb-0" id="needed">Cosa serve</h2>
                    </div>
                </div>
                <div class="card-body p-0">
                    <div class="cmp-ul-list" id="needed-recap"></div>
                </div>
            </div>
        </div>

        <div class="address-wrapper mb-50">
            <h2 class="title-xxlarge mb-10" id="address">Indirizzo</h2>
            <div class="cmp-card-img row mx-auto">
            <div class="col-11 col-lg-6 px-0">
                <div
                class="card card-teaser card-teaser-info rounded shadow-sm"
                >
                <div
                    class="card-body align-items-center card-body d-flex justify-content-between"
                >
                    <div class="left">
                    <span class="title-small" id="office-recap"></span>
                    <p class="subtitle-small mb-0" id="address-recap"></p>
                    </div>
                </div>
                </div>
            </div>
            </div>
        </div>

        <div class="cmp-icon-list">
            <h2 class="title-xxlarge mt-40 mb-2 mb-lg-4" id="calendar">
            Aggiungi al tuo calendario
            </h2>
            <div class="link-list-wrapper">
            <ul class="link-list mt-3">
                <li class="">
                <a
                    class="list-item icon-left t-primary title-small-semi-bold"
                    href="#"
                >
                    <span class="list-item-title-icon-wrapper">
                    <svg
                        class="icon icon-sm align-self-start icon-primary icon-color" aria-hidden="true"
                    >
                        <use
                        href="#it-calendar"
                        ></use>
                    </svg>
                    <span
                        class="list-item-title title-small-semi-bold fw-normal"
                        >Outlook</span
                    >
                    </span>
                </a>
                </li>
                <li class="">
                <a
                    class="list-item icon-left t-primary title-small-semi-bold"
                    href="#"
                >
                    <span class="list-item-title-icon-wrapper">
                    <svg
                        class="icon icon-sm align-self-start icon-primary icon-color" aria-hidden="true"
                    >
                        <use
                        href="#it-calendar"
                        ></use>
                    </svg>
                    <span
                        class="list-item-title title-small-semi-bold fw-normal"
                        >Google Calendar</span
                    >
                    </span>
                </a>
                </li>
                <li class="">
                <a
                    class="list-item icon-left t-primary title-small-semi-bold"
                    href="#"
                >
                    <span class="list-item-title-icon-wrapper">
                    <svg
                        class="icon icon-sm align-self-start icon-primary icon-color" aria-hidden="true"
                    >
                        <use
                        href="#it-calendar"
                        ></use>
                    </svg>
                    <span
                        class="list-item-title title-small-semi-bold fw-normal"
                        >iCloud Calendar</span
                    >
                    </span>
                </a>
                </li>
            </ul>
            </div>
        </div>
        </div>
    </div>
</div>
