<?php

declare(strict_types=1);

namespace App\Payment;

/** Conséquence d'un paiement traité, à traduire en message et redirection par le contrôleur. */
enum PaymentFeedback
{
    /** Transition « pay » appliquée, stock décrémenté. */
    case Paid;
    /** Paiement refusé : la commande reste « pending_payment » et peut être repayée. */
    case Declined;
    /** Transition « cancel » appliquée à la demande du client. */
    case Abandoned;
    /** Rupture de stock au paiement : commande annulée, rien n'a été débité. */
    case OutOfStock;
    /** La commande a changé d'état entre-temps (double clic, requête concurrente) : rien n'est fait. */
    case AlreadyProcessed;
    /** Interblocage ou délai de verrou dépassé : transaction annulée, rien n'a été débité, à réessayer. */
    case TemporaryFailure;
    /** Interblocage ou délai de verrou à l'abandon : l'annulation n'est pas enregistrée, à réessayer. */
    case AbandonTemporaryFailure;
}
