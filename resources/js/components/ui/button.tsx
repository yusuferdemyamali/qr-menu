import { Slot } from "@radix-ui/react-slot"
import { cva, type VariantProps } from "class-variance-authority"
import * as React from "react"

import { cn } from "@/lib/utils"

const buttonVariants = cva(
  "inline-flex items-center justify-center gap-2 text-center rounded-[12px] text-sm font-semibold transition-all duration-150 ease-[cubic-bezier(0.2,0.8,0.2,1)] disabled:pointer-events-none disabled:opacity-50 [&_svg]:pointer-events-none [&_svg:not([class*='size-'])]:size-4 [&_svg]:shrink-0 outline-none focus-visible:outline-2 focus-visible:outline-offset-3 focus-visible:outline-ring aria-invalid:border-destructive motion-reduce:transition-none",
  {
    variants: {
      variant: {
        default:
          "bg-primary text-primary-foreground shadow-[0_2px_8px_rgb(24_37_28/0.06)] border border-transparent hover:bg-brand-accent-hover active:bg-brand-accent-active",
        destructive:
          "bg-destructive text-destructive-foreground shadow-xs hover:brightness-110 active:brightness-95 focus-visible:outline-destructive/40",
        outline:
          "border border-input bg-card text-foreground shadow-xs hover:bg-muted hover:text-foreground",
        secondary:
          "bg-secondary text-secondary-foreground border border-transparent shadow-xs hover:bg-brand-muted-surface",
        ghost: "text-foreground hover:bg-muted",
        link: "text-foreground underline underline-offset-4 hover:text-foreground",
      },
      size: {
        default: "min-h-[44px] px-5 py-2.5 has-[>svg]:px-4",
        sm: "min-h-9 rounded-[10px] px-3 has-[>svg]:px-2.5",
        lg: "min-h-[48px] rounded-[12px] px-7 text-[15px] has-[>svg]:px-5",
        icon: "size-11 rounded-[12px]",
      },
    },
    defaultVariants: {
      variant: "default",
      size: "default",
    },
  }
)

function Button({
  className,
  variant,
  size,
  asChild = false,
  ...props
}: React.ComponentProps<"button"> &
  VariantProps<typeof buttonVariants> & {
    asChild?: boolean
  }) {
  const Comp = asChild ? Slot : "button"

  return (
    <Comp
      data-slot="button"
      className={cn(buttonVariants({ variant, size, className }))}
      {...props}
    />
  )
}

export { Button, buttonVariants }
