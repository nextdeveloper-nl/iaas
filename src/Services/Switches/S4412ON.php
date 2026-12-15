<?php

namespace NextDeveloper\IAAS\Services\Switches;

/**
 * Driver for the Dell S4412ON switch (switch_type = 's4412on').
 *
 * CLI syntax is currently the same as the Dell S6100 one, so everything is inherited from
 * DellS6100. Override a method here only when the S4412ON needs a different command.
 */
class S4412ON extends DellS6100
{
}
